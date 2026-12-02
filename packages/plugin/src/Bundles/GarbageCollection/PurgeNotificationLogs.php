<?php

namespace Solspace\Freeform\Bundles\GarbageCollection;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\PurgeNotificationLogsJob;
use Solspace\Freeform\Library\Bundles\FeatureBundle;

class PurgeNotificationLogs extends FeatureBundle
{
    private const CACHE_KEY = 'freeform-purge-notification-logs';
    private const CACHE_TTL = 60 * 60; // 1h

    public function __construct(private FreeformQueueHandler $queueHandler)
    {
        if (app()->runningInConsole()) {
            return;
        }

        SoftEvent::listen(
            RequestHandled::class,
            [$this, 'removeNotificationLogs']
        );
    }

    public function removeNotificationLogs(): void
    {
        if (!Freeform::getInstance()->isPro()) {
            return;
        }

        if (Freeform::isLocked(self::CACHE_KEY, self::CACHE_TTL)) {
            return;
        }

        $this->queueHandler->queueSingleJobInstance(new PurgeNotificationLogsJob());
    }
}
