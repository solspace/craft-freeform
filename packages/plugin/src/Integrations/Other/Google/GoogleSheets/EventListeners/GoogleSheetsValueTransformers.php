<?php

namespace Solspace\Freeform\Integrations\Other\Google\GoogleSheets\EventListeners;

use Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent;
use Solspace\Freeform\Fields\Interfaces\MultiValueInterface;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\Types\Other\GoogleSheetsIntegrationInterface;

class GoogleSheetsValueTransformers extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessValueEvent::class, [$this, 'transformArrayValues'])
        ;
    }

    public function transformArrayValues(ProcessValueEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof GoogleSheetsIntegrationInterface) {
            return;
        }

        $field = $event->getFreeformField();
        if (!$field instanceof MultiValueInterface || !\is_array($event->getValue())) {
            return;
        }

        $event->setValue(implode(', ', $event->getValue()));
    }
}
