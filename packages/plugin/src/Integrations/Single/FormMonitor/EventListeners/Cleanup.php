<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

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
        $plugin = $this->plugin();

        $isLocked = $plugin->lock->isLocked(self::CLEANUP_KEY, self::CLEANUP_TTL);
        if ($isLocked) {
            return;
        }

        if (!$this->formMonitorProvider->isFormMonitorEnabled()) {
            return;
        }

        app(FreeformQueueHandler::class)->push(new FormMonitorCleanupJob());
    }
}
