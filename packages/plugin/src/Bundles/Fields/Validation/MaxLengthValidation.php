<?php

namespace Solspace\Freeform\Bundles\Fields\Validation;

use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Fields\Interfaces\MaxLengthInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\CharacterCountHelper;

class MaxLengthValidation extends FeatureBundle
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
        if (!$field instanceof MaxLengthInterface) {
            return;
        }

        $value = $field->getValue();
        if (empty($value)) {
            return;
        }

        $maxLength = $field->getMaxLength();
        if ($maxLength <= 0) {
            return;
        }

        if (CharacterCountHelper::count($value) > $maxLength) {
            $field->addError(
                Freeform::t(
                    'Value must be no more than {maxLength} characters',
                    ['maxLength' => $maxLength]
                )
            );
        }
    }
}
