<?php

namespace Solspace\Freeform\Bundles\Form\HiddenInputs;

use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Fields\Implementations\HiddenField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class HiddenFormFields extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderAfterOpenTagEvent::class, [$this, 'attachInput'])
        ;
    }

    public function attachInput(RenderTagEvent $event): void
    {
        $hiddenFields = $event->getForm()->getFields()->getList(HiddenField::class);

        foreach ($hiddenFields as $field) {
            $event->addChunk($field->renderInput());
        }
    }
}
