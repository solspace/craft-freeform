<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\PhoneField;

use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Fields\Implementations\Pro\PhoneField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class PhoneFieldBundle extends FeatureBundle
{
    private const SCRIPT_PATH = 'js/scripts/front-end/fields/phone.js';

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
        $event->addScript('field.phone', self::SCRIPT_PATH);
    }

    public function attachScripts(RenderTagEvent $event): void
    {
        $generateTag = $event->isGenerateTag();
        if (!$generateTag && !request()->isCpRequest()) {
            return;
        }

        foreach ($event->getForm()->getLayout()->getFieldsWithRepeaterChildren() as $field) {
            if ($field instanceof PhoneField && $field->isInternational()
                && ($generateTag || $field->getParentField() instanceof RepeaterField)
            ) {
                $event->addScript(self::SCRIPT_PATH);

                return;
            }
        }
    }
}
