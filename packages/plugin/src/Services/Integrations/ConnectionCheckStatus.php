<?php

namespace Solspace\Freeform\Services\Integrations;

use craft\db\Migration;
use GuzzleHttp\Exception\RequestException;
use Solspace\Freeform\Library\Integrations\APIIntegration;
use Solspace\Freeform\Library\Migrations\ForeignKey;
use Solspace\Freeform\Library\Migrations\Table;
use Solspace\Freeform\Models\IntegrationModel;
use yii\db\Connection;
use yii\db\Query;
use yii\mutex\Mutex;

class ConnectionCheckStatus
{
    private const TABLE = '{{%freeform_integration_checks}}';
    private const SUMMARY_MAX_LENGTH = 255;

    public function __construct(
        private Connection $db,
        private string $securityKey,
        private Mutex $mutex,
    ) {}

    public static function fromCraft(): self
    {
        return new self(
            \Craft::$app->getDb(),
            \Craft::$app->getConfig()->getGeneral()->securityKey,
            \Craft::$app->getMutex(),
        );
    }

    public static function definition(Migration $migration): Table
    {
        return (new Table('freeform_integration_checks'))
            ->addField('id', $migration->primaryKey())
            ->addField('integrationId', $migration->integer()->notNull())
            ->addField('fingerprint', $migration->string(64)->notNull())
            ->addField('checkedAt', $migration->bigInteger()->notNull())
            ->addField('failed', $migration->boolean()->notNull())
            ->addField('failedSince', $migration->bigInteger())
            ->addField('summary', $migration->string(self::SUMMARY_MAX_LENGTH))
            ->addIndex(['integrationId'], true)
            ->addForeignKey('integrationId', 'freeform_integrations', 'id', ForeignKey::CASCADE)
        ;
    }

    public static function checkTimestamp(): int
    {
        return (int) (microtime(true) * 1_000_000);
    }

    public static function isPushAuthorizationFailure(\Throwable $failure): bool
    {
        // A 403 can be specific to the form's mapped resource, such as a Jira project.
        return $failure instanceof RequestException && 401 === $failure->getResponse()?->getStatusCode();
    }

    public function isAvailable(): bool
    {
        return null !== $this->db->getTableSchema(self::TABLE);
    }

    /** @param IntegrationModel[] $integrations */
    public function getStatuses(array $integrations): array
    {
        $eligible = array_filter(
            $integrations,
            static fn (IntegrationModel $integration) => null !== $integration->id && $integration->enabled && is_a($integration->class ?? '', APIIntegration::class, true)
        );
        if (!$eligible) {
            return [];
        }

        // Keep navigation available while an updated checkout is waiting for Craft's migration.
        $rows = $this->isAvailable()
            ? (new Query())->from(self::TABLE)
                ->where(['integrationId' => array_map(static fn (IntegrationModel $integration) => $integration->id, array_values($eligible))])
                ->indexBy('integrationId')->all($this->db)
            : [];
        $statuses = [];
        foreach ($eligible as $integration) {
            $row = $rows[$integration->id] ?? null;
            if (!$integration->connectionEstablished || ($row['fingerprint'] ?? null) !== $this->fingerprint($integration)) {
                $statuses[$integration->id] = ['status' => 'awaiting', 'summary' => null, 'failedSince' => null, 'checkedAt' => null];

                continue;
            }

            $failed = (bool) $row['failed'];
            $statuses[$integration->id] = [
                'status' => $failed ? 'error' : 'authorized',
                'summary' => $failed ? $row['summary'] : null,
                'checkedAt' => (int) $row['checkedAt'],
                'failedSince' => $failed && null !== $row['failedSince'] ? (int) $row['failedSince'] : null,
            ];
        }

        return $statuses;
    }

    /** @return null|array{event: string, failedSince: ?int} An incident opened or closed by this check. */
    public function record(IntegrationModel $integration, string $status, ?string $summary, int $checkedAt, int $lockTimeout = 2): ?array
    {
        if (null === $integration->id || !$integration->enabled || !$integration->connectionEstablished || !\in_array($status, ['error', 'authorized'], true) || !$this->db->getTableSchema(self::TABLE)) {
            return null;
        }

        $lock = 'freeform:connection-check:'.$integration->uid;
        if (!$this->mutex->acquire($lock, $lockTimeout)) {
            return null;
        }

        try {
            $key = ['integrationId' => $integration->id];
            $previous = (new Query())->from(self::TABLE)->where($key)->one($this->db);
            if ($previous && (int) $previous['checkedAt'] >= $checkedAt) {
                return null;
            }

            $fingerprint = $this->fingerprint($integration);
            $failed = 'error' === $status;
            $alreadyFailed = $previous && $previous['fingerprint'] === $fingerprint && (bool) $previous['failed'];
            // Legacy cache entries did not have a timestamp. Keep their start time unknown.
            $failedSince = $alreadyFailed ? $previous['failedSince'] : (0 === $checkedAt ? null : time());
            // Legacy cache data can contain free-form text. Keep the error even if its summary is unusable.
            if (null !== $summary && (!mb_check_encoding($summary, 'UTF-8') || mb_strlen($summary, 'UTF-8') > self::SUMMARY_MAX_LENGTH)) {
                $summary = null;
            }

            $values = [
                'fingerprint' => $fingerprint,
                'checkedAt' => $checkedAt,
                'failed' => $failed,
                'failedSince' => $failed ? $failedSince : null,
                'summary' => $failed ? $summary : null,
                'dateUpdated' => gmdate('Y-m-d H:i:s'),
            ];
            $this->db->createCommand()->upsert(self::TABLE, $key + $values + ['dateCreated' => $values['dateUpdated']], $values)->execute();

            if ($failed && !$alreadyFailed) {
                return ['event' => 'integration-error', 'failedSince' => $failedSince];
            }

            // A successful check after reauthorization can close the previous configuration’s issue.
            if (!$failed && $previous && (bool) $previous['failed']) {
                return [
                    'event' => 'integration-recovered',
                    'failedSince' => null === $previous['failedSince'] ? null : (int) $previous['failedSince'],
                ];
            }

            return null;
        } finally {
            $this->mutex->release($lock);
        }
    }

    public function carryForwardAfterTokenRefresh(IntegrationModel $previous, IntegrationModel $updated): void
    {
        if ($this->isAvailable()) {
            $this->db->createCommand()->update(
                self::TABLE,
                ['fingerprint' => $this->fingerprint($updated)],
                ['integrationId' => $previous->id, 'fingerprint' => $this->fingerprint($previous)],
            )->execute();
        }
    }

    public function fingerprint(IntegrationModel $integration): string
    {
        return hash_hmac('sha256', serialize([
            $integration->class,
            $integration->enabled,
            $integration->metadata,
        ]), $this->securityKey);
    }
}
