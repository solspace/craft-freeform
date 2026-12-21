<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Integrations\Single\FormMonitor\Jobs\FormMonitorCleanupJob;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Library\Bundles\FeatureBundle;

class Cleanup extends FeatureBundle
{
    private const CLEANUP_KEY = 'form-monitor-cleanup';
    private const CLEANUP_TTL = 60 * 60 * 24; // 1 day

    public function __construct(private FormMonitorProvider $formMonitorProvider)
    {
        if (app()->runningInConsole()) {
            return;
        }

        if (!$this->formMonitorProvider->isFormMonitorEnabled()) {
            return;
        }

        if (!$this->isQueueReady()) {
            return;
        }

        if ($this->plugin()->lock->isLocked(self::CLEANUP_KEY, self::CLEANUP_TTL)) {
            return;
        }

        app(FreeformQueueHandler::class)->push(new FormMonitorCleanupJob());
    }

    private function isQueueReady(): bool
    {
        $connection = (string) config('queue.default', 'sync');
        $driver = (string) config("queue.connections.{$connection}.driver", $connection);
        if ('database' !== $driver) {
            return true;
        }

        $table = (string) config("queue.connections.{$connection}.table", 'jobs');
        $databaseConnection = config("queue.connections.{$connection}.connection");

        try {
            return Schema::connection($databaseConnection)->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
