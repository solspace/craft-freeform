<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\ConditionalField;

use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Fields\Implementations\Pro\CalculationField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ConditionalFieldBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderAfterOpenTagEvent::class, [$this, 'attachInput'])
        ;
    }

    public function attachInput(RenderTagEvent $event): void
    {
        $calculationFields = $event->getForm()->getCurrentPage()->getFields()->getList(CalculationField::class);

        foreach ($calculationFields as $field) {
            if (!$field->canRender()) {
                $event->addChunk($field->renderInput());
            }
        }
    }
}
