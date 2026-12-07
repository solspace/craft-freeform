<?php

namespace Solspace\Freeform\Services\Integrations;

use craft\helpers\Queue;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\CheckIntegrationsJob;
use Solspace\Freeform\Library\Integrations\APIIntegration;

class ScheduledConnectionChecks
{
    private const LOCK = 'freeform:automatic-connection-checks';
    private const ENQUEUE_LOCK = self::LOCK.':enqueue';
    private const PENDING = 'freeform:automatic-connection-checks:pending';
    private const NEXT_BATCH = 'freeform:automatic-connection-checks:next-batch';
    private const BATCH_INTERVAL = 300;
    private const BATCH_SIZE = 5;
    private const CHECK_INTERVAL = 86400;
    private const RETRY_INTERVAL = 3600;

    public function __construct(private ConnectionCheckRunner $runner) {}

    public function enqueue(): void
    {
        $cache = \Craft::$app->getCache();
        $mutex = \Craft::$app->getMutex();
        if ($cache->exists(self::PENDING) || $cache->exists(self::NEXT_BATCH) || !$mutex->acquire(self::ENQUEUE_LOCK, 0)) {
            return;
        }

        try {
            if ($cache->exists(self::PENDING) || $cache->exists(self::NEXT_BATCH)) {
                return;
            }

            $cache->set(self::NEXT_BATCH, true, self::BATCH_INTERVAL);
            if (!$this->getDue(ConnectionCheckStatus::fromCraft())) {
                return;
            }

            $token = \Craft::$app->getSecurity()->generateRandomString();
            $cache->set(self::PENDING, $token, self::RETRY_INTERVAL);
            // Leave submission work ahead of these background probes.
            $priority = max(2048, (Freeform::getInstance()->settings->getQueuePriority() ?? 1024) + 1);
            if (null === Queue::push(new CheckIntegrationsJob(['token' => $token]), $priority)) {
                $cache->delete(self::PENDING);
            }
        } catch (\Throwable) {
            $cache->delete(self::PENDING);
            \Craft::warning('Freeform could not queue automatic integration checks.', __METHOD__);
        } finally {
            $mutex->release(self::ENQUEUE_LOCK);
        }
    }

    public function checkBatch(string $token): void
    {
        $cache = \Craft::$app->getCache();
        $mutex = \Craft::$app->getMutex();
        if ($cache->get(self::PENDING) !== $token || !$mutex->acquire(self::LOCK, 0)) {
            return;
        }

        try {
            if ($cache->get(self::PENDING) !== $token) {
                return;
            }

            $checks = ConnectionCheckStatus::fromCraft();
            foreach (\array_slice($this->getDue($checks), 0, self::BATCH_SIZE, true) as $retryKey => $model) {
                // Inconclusive checks keep the last confirmed status and retry after a pause.
                $cache->set($retryKey, true, self::RETRY_INTERVAL);

                try {
                    $integration = $model->getIntegrationObject();
                    if ($integration instanceof APIIntegration) {
                        $this->runner->run($model, $integration, background: true);
                    }
                } catch (\Throwable) {
                    \Craft::warning('Freeform could not complete an automatic integration check.', __METHOD__);
                }
            }
        } finally {
            if ($cache->get(self::PENDING) === $token) {
                $cache->delete(self::PENDING);
            }
            $mutex->release(self::LOCK);
        }
    }

    private function getDue(ConnectionCheckStatus $checks): array
    {
        if (!$checks->isAvailable()) {
            return [];
        }

        $models = Freeform::getInstance()->integrations->getConnectedIntegrationsForChecks();
        $statuses = $checks->getStatuses($models);
        $cutoff = ConnectionCheckStatus::checkTimestamp() - self::CHECK_INTERVAL * 1_000_000;
        $cache = \Craft::$app->getCache();
        $due = [];

        foreach ($models as $model) {
            $status = $statuses[$model->id] ?? null;
            if (!$model->connectionEstablished || !$status || ($status['checkedAt'] ?? 0) > $cutoff) {
                continue;
            }

            $retryKey = self::LOCK.':'.$model->id.':'.$checks->fingerprint($model);
            if (!$cache->exists($retryKey)) {
                $due[$retryKey] = $model;
            }
        }

        return $due;
    }
}
