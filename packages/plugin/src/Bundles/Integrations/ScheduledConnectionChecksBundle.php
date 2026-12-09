<?php

namespace Solspace\Freeform\Bundles\Integrations;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Services\Integrations\ScheduledConnectionChecks;

class ScheduledConnectionChecksBundle extends FeatureBundle
{
    public function __construct(private ScheduledConnectionChecks $checks)
    {
        if (!$this->plugin()->isInstalled || app()->runningInConsole()) {
            return;
        }

        // Queue before response preparation, like digests, so Craft can launch its automatic runner.
        Event::listen(RequestHandled::class, [$this, 'enqueueChecks']);
    }

    public function enqueueChecks(): void
    {
        $this->checks->enqueue();
    }
}
