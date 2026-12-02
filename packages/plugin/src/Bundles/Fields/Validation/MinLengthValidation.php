<?php

namespace Solspace\Freeform\Bundles\Fields\Validation;

use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Fields\Interfaces\MinLengthInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class MinLengthValidation extends FeatureBundle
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
        if (!$field instanceof MinLengthInterface) {
            return;
        }

        $value = $field->getValue();
        if (empty($value)) {
            return;
        }

        $minLength = $field->getMinLength();
        if ($minLength <= 0) {
            return;
        }

        if (\strlen($value) < $minLength) {
            $field->addError(
                Freeform::t(
                    'Value must be at least {minLength} characters',
                    ['minLength' => $minLength],
                )
            );
        }
    }
}
