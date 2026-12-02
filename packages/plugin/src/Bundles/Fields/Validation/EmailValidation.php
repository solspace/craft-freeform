<?php

namespace Solspace\Freeform\Bundles\Fields\Validation;

use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\NoRFCWarningsValidation;
use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class EmailValidation extends FeatureBundle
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
        if (!$field instanceof EmailField) {
            return;
        }

        $value = trim($field->getValue());
        if (empty($value)) {
            return;
        }

        $validator = new EmailValidator();
        $hasDot = preg_match('/@.+\..+$/', $value);

        if (!$hasDot || !$validator->isValid($value, new NoRFCWarningsValidation())) {
            $field->addError(
                Freeform::t(
                    '{email} is not a valid email address',
                    ['email' => $value],
                )
            );
        }
    }
}
