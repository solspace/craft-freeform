<?php

namespace Solspace\Freeform\Bundles\GarbageCollection;

use CraftCms\Cms\GarbageCollection\Events\RunningGarbageCollection;
use Illuminate\Support\Facades\Event;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Services\QueuedFormGenerationService;

class FormGenerationGarbageCollector extends FeatureBundle
{
    public function __construct()
    {
        Event::listen(RunningGarbageCollection::class, static function () {
            app(QueuedFormGenerationService::class)->prune();
        });
    }
}
