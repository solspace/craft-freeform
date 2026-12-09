<?php

namespace Solspace\Freeform\Bundles\GarbageCollection;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\PurgeUnfinalizedAssetsJob;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Services\SettingsService;

class UnfinalizedAssetCollector extends FeatureBundle
{
    private const CACHE_KEY = 'freeform-unfinalized-assets';
    private const CACHE_TTL = 60 * 60; // 1h

    public function __construct(
        private SettingsService $settings,
        private FreeformQueueHandler $queueHandler,
    ) {
        if (app()->runningInConsole()) {
            return;
        }

        SoftEvent::listen(
            RequestHandled::class,
            [$this, 'removeUnfinalizedAssets']
        );
    }

    public function removeUnfinalizedAssets(): void
    {
        if (Freeform::isLocked(self::CACHE_KEY, self::CACHE_TTL)) {
            return;
        }

        $assetAge = $this->settings->getPurgableUnfinalizedAssetAgeInMinutes();
        if ($assetAge > 0) {
            $this->queueHandler->queueSingleJobInstance(new PurgeUnfinalizedAssetsJob(['age' => $assetAge]));
        }
    }
}
