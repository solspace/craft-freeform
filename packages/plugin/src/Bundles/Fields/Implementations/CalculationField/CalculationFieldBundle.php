<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\CalculationField;

use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Fields\Implementations\Pro\CalculationField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class CalculationFieldBundle extends FeatureBundle
{
    private const SCRIPT_PATH = 'js/scripts/front-end/fields/calculation.js';

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CollectScriptsEvent::class, [$this, 'collectScripts'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderBeforeClosingTagEvent::class, [$this, 'attachScripts'])
        ;
    }

    public function collectScripts(CollectScriptsEvent $event): void
    {
        $event->addScript('field.calculation', self::SCRIPT_PATH);
    }

    public function attachScripts(RenderTagEvent $event): void
    {
        if (!$event->isGenerateTag()) {
            return;
        }

        $form = $event->getForm();
        if (!$form->getLayout()->hasFields(CalculationField::class)) {
            return;
        }

        $event->addScript(self::SCRIPT_PATH);
    }
}
