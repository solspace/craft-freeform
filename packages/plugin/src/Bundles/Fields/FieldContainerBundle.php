<?php

namespace Solspace\Freeform\Bundles\Fields;

use Solspace\Freeform\Events\Fields\CompileFieldAttributesEvent;
use Solspace\Freeform\Library\Attributes\FieldAttributesCollection;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class FieldContainerBundle extends FeatureBundle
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
        $request = request();
        if ($request->isCpRequest()) {
            $isFreeform = 'freeform' === $request->segment(1);
            $isApi = 'api' === $request->segment(2);
            $isForms = 'forms' === $request->segment(3);
            $isWidget = 'widgets' === $request->segment(4);

            // Builder metadata omits frontend hooks. Rendered previews and
            // dashboard forms need them for validation and conditional behavior.
            if ($isFreeform && $isApi && $isForms && !$isWidget && !$field->getForm()->isPreview()) {
                return;
            }
        }

        $event
            ->getAttributes()
            ->getContainer()
            ->replace('data-field-container', $field->getHandle())
            ->replace('data-field-type', $field->getType())
        ;
    }
}
