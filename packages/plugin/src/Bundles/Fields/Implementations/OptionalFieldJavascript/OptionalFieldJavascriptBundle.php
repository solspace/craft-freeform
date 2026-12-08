<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\OptionalFieldJavascript;

use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Fields\Implementations\Pro\DatetimeField;
use Solspace\Freeform\Fields\Implementations\Pro\PhoneField;
use Solspace\Freeform\Fields\Implementations\Pro\SignatureField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use yii\base\Event;

class OptionalFieldJavascriptBundle extends FeatureBundle
{
    public function __construct()
    {
        Event::on(
            Form::class,
            Form::EVENT_ATTACH_TAG_ATTRIBUTES,
            [$this, 'attachAttributes'],
        );
    }

    public function attachAttributes(AttachFormAttributesEvent $event): void
    {
        $form = $event->getForm();
        $attributes = $form->getAttributes();
        foreach ($form->getLayout()->getFieldsWithRepeaterChildren() as $field) {
            if ($field instanceof DatetimeField && $field->isUseDatepicker()) {
                $attributes->set('data-scripts-datepicker', true);
            }

            if ($field instanceof PhoneField && $field->isUseJsMask()) {
                $attributes->set('data-scripts-js-mask', true);
            }

            if ($field instanceof SignatureField) {
                $attributes->set('data-scripts-signature', true);
            }
        }
    }
}
