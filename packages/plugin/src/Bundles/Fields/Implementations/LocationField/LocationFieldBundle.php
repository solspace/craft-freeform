<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\LocationField;

use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Fields\Implementations\Pro\LocationField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class LocationFieldBundle extends FeatureBundle
{
    private const SCRIPT_PATH = 'js/scripts/front-end/fields/location.js';
    private const STYLE_PATH = 'css/front-end/fields/location.css';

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
        $event->addScript('field.location', self::SCRIPT_PATH);
        $event->addStylesheet('field.location', self::STYLE_PATH);
    }

    public function attachScripts(RenderTagEvent $event): void
    {
        $generateTag = $event->isGenerateTag();
        if (!$generateTag && !request()->isCpRequest()) {
            return;
        }

        foreach ($event->getForm()->getLayout()->getFieldsWithRepeaterChildren() as $field) {
            if ($field instanceof LocationField && ($generateTag || $field->getParentField() instanceof RepeaterField)) {
                $event->addScript(self::SCRIPT_PATH);
                $event->addStylesheet(self::STYLE_PATH);

                return;
            }
        }
    }
}
