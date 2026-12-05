<?php

namespace Solspace\Freeform\Services\Integrations;

use GuzzleHttp\Exception\RequestException;
use Solspace\Freeform\Models\IntegrationModel;
use yii\caching\CacheInterface;
use yii\mutex\Mutex;

class ConnectionCheckCache
{
    private const RETENTION = 30 * 86400;

    public function __construct(
        private CacheInterface $cache,
        private string $securityKey,
        private Mutex $mutex,
    ) {}

    public static function fromCraft(): self
    {
        return new self(
            \Craft::$app->getCache(),
            \Craft::$app->getConfig()->getGeneral()->securityKey,
            \Craft::$app->getMutex(),
        );
    }

    public function recordPushFailure(IntegrationModel $integration, \Throwable $failure): void
    {
        // A 403 can be specific to the form's mapped resource, such as a Jira project.
        if ($integration->connectionEstablished && self::isPushAuthorizationFailure($failure)) {
            $this->record($integration, 'error', 'Authorization failed.', 0);
        }
    }

    public static function isPushAuthorizationFailure(\Throwable $failure): bool
    {
        return $failure instanceof RequestException && 401 === $failure->getResponse()?->getStatusCode();
    }

    public function getError(IntegrationModel $integration): bool|string
    {
        return $integration->connectionEstablished ? $this->cache->get($this->key($integration)) : false;
    }

    /** Returns true only when this configuration enters the error state. */
    public function record(IntegrationModel $integration, string $status, ?string $summary = null, int $lockTimeout = 2): bool
    {
        if (!\in_array($status, ['error', 'authorized'], true)) {
            return false;
        }

        $key = $this->key($integration);
        $lock = 'freeform:connection-check:'.$integration->uid;
        if (!$this->mutex->acquire($lock, $lockTimeout)) {
            return false;
        }

        try {
            if ('error' !== $status) {
                $this->cache->delete($key);

                return false;
            }

            $alreadyFailed = false !== $this->cache->get($key);
            $saved = $this->cache->set($key, $summary ?? true, self::RETENTION);

            return $saved && !$alreadyFailed;
        } finally {
            $this->mutex->release($lock);
        }
    }

    private function key(IntegrationModel $integration): array
    {
        // A check started before a settings change belongs to the previous configuration.
        $configuration = serialize([
            $integration->class,
            $integration->enabled,
            $integration->metadata,
        ]);

        return [
            'freeform',
            'integration-connection-error',
            $integration->uid,
            hash_hmac('sha256', $configuration, $this->securityKey),
        ];
    }
}
