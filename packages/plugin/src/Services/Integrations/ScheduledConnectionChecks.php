<?php

namespace Solspace\Freeform\Services\Integrations;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\CheckIntegrationsJob;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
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
        $lock = Cache::lock(self::ENQUEUE_LOCK, 30);
        if (Cache::has(self::PENDING) || Cache::has(self::NEXT_BATCH) || !$lock->get()) {
            return;
        }

        try {
            if (Cache::has(self::PENDING) || Cache::has(self::NEXT_BATCH)) {
                return;
            }

            Cache::put(self::NEXT_BATCH, true, self::BATCH_INTERVAL);
            if (!$this->getDue(ConnectionCheckStatus::fromCraft())) {
                return;
            }

            $token = Str::random(32);
            Cache::put(self::PENDING, $token, self::RETRY_INTERVAL);
            // Leave submission work ahead of these background probes.
            $priority = max(2048, (Freeform::getInstance()->settings->getQueuePriority() ?? 1024) + 1);
            app(FreeformQueueHandler::class)->push(new CheckIntegrationsJob($token), $priority);
        } catch (\Throwable) {
            Cache::forget(self::PENDING);
            Log::warning('Freeform could not queue automatic integration checks.');
        } finally {
            $lock->release();
        }
    }

    public function checkBatch(string $token): void
    {
        $lock = Cache::lock(self::LOCK, self::RETRY_INTERVAL);
        if (Cache::get(self::PENDING) !== $token || !$lock->get()) {
            return;
        }

        try {
            if (Cache::get(self::PENDING) !== $token) {
                return;
            }

            $checks = ConnectionCheckStatus::fromCraft();
            foreach (\array_slice($this->getDue($checks), 0, self::BATCH_SIZE, true) as $retryKey => $model) {
                // Inconclusive checks keep the last confirmed status and retry after a pause.
                Cache::put($retryKey, true, self::RETRY_INTERVAL);

                try {
                    $integration = $model->getIntegrationObject();
                    if ($integration instanceof APIIntegration) {
                        $this->runner->run($model, $integration, background: true);
                    }
                } catch (\Throwable) {
                    Log::warning('Freeform could not complete an automatic integration check.');
                }
            }
        } finally {
            if (Cache::get(self::PENDING) === $token) {
                Cache::forget(self::PENDING);
            }
            $lock->release();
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
        $due = [];

        foreach ($models as $model) {
            $status = $statuses[$model->id] ?? null;
            if (!$model->connectionEstablished || !$status || ($status['checkedAt'] ?? 0) > $cutoff) {
                continue;
            }

            $retryKey = self::LOCK.':'.$model->id.':'.$checks->fingerprint($model);
            if (!Cache::has($retryKey)) {
                $due[$retryKey] = $model;
            }
        }

        return $due;
    }
}
