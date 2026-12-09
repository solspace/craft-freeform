<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\MaxLength;

use Solspace\Freeform\Events\Fields\CompileFieldAttributesEvent;
use Solspace\Freeform\Fields\Interfaces\MaxLengthInterface;
use Solspace\Freeform\Library\Attributes\FieldAttributesCollection;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class MaxLengthBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CompileFieldAttributesEvent::class, [$this, 'updateContainerAttributes'])
        ;
    }

    public function updateContainerAttributes(CompileFieldAttributesEvent $event): void
    {
        if (FieldAttributesCollection::class !== $event->getClass()) {
            return;
        }

        $field = $event->getField();
        if (!$field instanceof MaxLengthInterface) {
            return;
        }

        if (!$field->getMaxLength()) {
            return;
        }

        $event
            ->getAttributes()
            ->getInput()
            ->setIfEmpty('maxlength', $field->getMaxLength())
        ;
    }
}
