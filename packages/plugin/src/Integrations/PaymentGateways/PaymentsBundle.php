<?php

namespace Solspace\Freeform\Integrations\PaymentGateways;

use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\ClassMapHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;

class PaymentsBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterIntegrationTypesEvent::class, [$this, 'registerTypes'])
        ;
    }

    public static function getPriority(): int
    {
        return 900;
    }

    public function registerTypes(RegisterIntegrationTypesEvent $event): void
    {
        $path = ResourceUrlHelper::alias('@freeform/Integrations/PaymentGateways');

        $classMap = ClassMapHelper::getMap($path);
        $classes = array_keys($classMap);

        foreach ($classes as $class) {
            $event->addType($class);
        }
    }
}
