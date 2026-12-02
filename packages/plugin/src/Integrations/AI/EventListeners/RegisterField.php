<?php

namespace Solspace\Freeform\Integrations\AI\EventListeners;

use Solspace\Freeform\Bundles\Fields\Types\RegisterFieldTypesEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class RegisterField extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterFieldTypesEvent::class, [$this, 'registerFieldTypes'])
        ;
    }

    public function registerFieldTypes(RegisterFieldTypesEvent $event): void
    {
        $hasAiIntegration = Freeform::getInstance()
            ->integrations
            ->isIntegrationTypeEnabled('ai')
        ;

        if ($hasAiIntegration) {
            $event->addType(AiField::class);
        }
    }
}
