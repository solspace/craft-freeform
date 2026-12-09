<?php

namespace Solspace\Freeform\Services\Integrations;

use CraftCms\Cms\Database\Migration;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Library\Integrations\APIIntegration;
use Solspace\Freeform\Library\Migrations\ForeignKey;
use Solspace\Freeform\Library\Migrations\Table;
use Solspace\Freeform\Models\IntegrationModel;

class ConnectionCheckStatus
{
    private const TABLE = 'freeform_integration_checks';
    private const SUMMARY_MAX_LENGTH = 255;

    public function __construct(private string $securityKey) {}

    public static function fromCraft(): self
    {
        $securityKey = SecurityHelper::getSecurityKey();
        if (null === $securityKey) {
            throw new \RuntimeException('Craft has no configured key for integration connection checks.');
        }

        return new self($securityKey);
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
        return Schema::hasTable(self::TABLE);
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
            ? DB::table(self::TABLE)
                ->whereIn('integrationId', array_map(static fn (IntegrationModel $integration) => $integration->id, array_values($eligible)))
                ->get()
                ->keyBy('integrationId')
                ->map(static fn (object $row): array => (array) $row)
                ->all()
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
        if (null === $integration->id || !$integration->enabled || !$integration->connectionEstablished || !\in_array($status, ['error', 'authorized'], true) || !$this->isAvailable()) {
            return null;
        }

        $lock = Cache::lock('freeform:connection-check:'.$integration->uid, 30);

        try {
            $acquired = $lockTimeout > 0 ? $lock->block($lockTimeout) : $lock->get();
        } catch (LockTimeoutException) {
            return null;
        }
        if (!$acquired) {
            return null;
        }

        try {
            $key = ['integrationId' => $integration->id];
            $previous = (array) DB::table(self::TABLE)->where($key)->first();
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
            DB::table(self::TABLE)->upsert(
                $key + $values + ['dateCreated' => $values['dateUpdated'], 'uid' => (string) Str::uuid()],
                ['integrationId'],
                array_keys($values),
            );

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
            $lock->release();
        }
    }

    public function carryForwardAfterTokenRefresh(IntegrationModel $previous, IntegrationModel $updated): void
    {
        if ($this->isAvailable()) {
            DB::table(self::TABLE)
                ->where(['integrationId' => $previous->id, 'fingerprint' => $this->fingerprint($previous)])
                ->update(['fingerprint' => $this->fingerprint($updated)])
            ;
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
