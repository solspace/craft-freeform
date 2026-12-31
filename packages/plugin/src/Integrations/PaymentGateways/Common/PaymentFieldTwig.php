<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Common;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Stripe\PaymentIntent;
use Twig\Error\Error as TwigError;

final class PaymentFieldTwig
{
    public const SETTING = 'allowAdvancedPaymentTwig';

    public static function render(Form $form, PaymentTwigFieldInterface $field, IsolatedTwig $legacy, string $source, array $variables = [], ?string $fallback = null): string
    {
        $context = ['form' => $form] + $variables;

        try {
            return $field->allowsAdvancedPaymentTwig() && !BasicTwig::isBasic($source)
                ? $legacy->render($source, $context)
                : FormTemplateTwig::render($source, self::publicVariables($context));
        } catch (TwigError) {
            return $fallback ?? $form->getName();
        }
    }

    public static function publicVariables(array $variables): array
    {
        return array_map(static fn ($value) => match (true) {
            $value instanceof IntegrationInterface => ['id' => $value->getId(), 'name' => $value->getName(), 'handle' => $value->getHandle()],
            $value instanceof PaymentIntent => ['id' => $value->id, 'status' => $value->status, 'amount' => $value->amount, 'currency' => $value->currency],
            default => $value,
        }, $variables);
    }
}
