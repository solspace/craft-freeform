<?php

namespace Solspace\Freeform\Bundles\Fields\Validation;

use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Fields\Implementations\Pro\RangeField;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class RangeFieldValidation extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ValidateEvent::class, [$this, 'validate'])
        ;
    }

    public function validate(ValidateEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof RangeField) {
            return;
        }

        $value = $field->getValue();
        if (null === $value || '' === $value) {
            return; // Required-field validation handles missing values.
        }
        if ((!\is_int($value) && !\is_float($value) && !\is_string($value)) || !is_numeric($value) || !is_finite((float) $value)) {
            $field->addError(\CraftCms\Cms\t('Value must be numeric', [], 'freeform'));

            return;
        }
        $value = (float) $value;
        $min = $field->getMinValue();
        $max = $field->getMaxValue();
        if ($value < $min || $value > $max) {
            $field->addError(strtr(\CraftCms\Cms\t('The value must be between {{min}} and {{max}}', [], 'freeform'), ['{{min}}' => $min, '{{max}}' => $max]));

            return;
        }
        $steps = ($value - $min) / $field->getStep();
        if (!is_finite($steps) || abs($steps - round($steps)) > 1e-7) {
            $field->addError(strtr(\CraftCms\Cms\t('Choose a slider value in increments of {{step}} from {{min}}.', [], 'freeform'), ['{{step}}' => $field->getStep(), '{{min}}' => $min]));
        }
    }
}
