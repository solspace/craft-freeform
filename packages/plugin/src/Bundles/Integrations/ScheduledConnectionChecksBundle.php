<?php

namespace Solspace\Freeform\Bundles\Integrations;

use craft\web\Application;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Services\Integrations\ScheduledConnectionChecks;
use yii\base\Event;

class ScheduledConnectionChecksBundle extends FeatureBundle
{
    public function __construct(private ScheduledConnectionChecks $checks)
    {
        if (!$this->plugin()->isInstalled || \Craft::$app->getRequest()->getIsConsoleRequest()) {
            return;
        }

        // Queue before response preparation, like digests, so Craft can launch its automatic runner.
        Event::on(Application::class, Application::EVENT_AFTER_REQUEST, [$this, 'enqueueChecks']);
    }

    public function enqueueChecks(): void
    {
        $this->checks->enqueue();
    }
}
