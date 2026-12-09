<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

use Solspace\Freeform\Events\Freeform\RegisterSettingsNavigationEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Form Monitor settings nav. API: `Http\Controllers\FormMonitor\FormMonitorController`.
 */
class NavigationItem extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))->listen(
            RegisterSettingsNavigationEvent::class,
            static function (RegisterSettingsNavigationEvent $event) {
                $event->addNavigationItem(
                    'form-monitor',
                    Freeform::t('Form Monitor'),
                    'notices-and-alerts'
                );
            }
        );
    }
}
