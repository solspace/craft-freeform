<?php

namespace Solspace\Freeform\Attributes\Property\Validators;

use Solspace\Freeform\Attributes\Property\PropertyValidatorInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Twig\Error\Error as TwigError;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
class RestrictedTwig implements PropertyValidatorInterface
{
    public function validate(mixed $value): array
    {
        if (null === $value || '' === $value) {
            return [];
        }
        if (!\is_string($value)) {
            return [Freeform::t('Enter a text value.')];
        }

        try {
            FormTemplateTwig::validate($value);
        } catch (TwigError $error) {
            return [Freeform::t('Unavailable in restricted Twig. {detail}', ['detail' => FormTemplateTwig::formatError($error)])];
        }

        return [];
    }
}
