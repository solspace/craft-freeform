<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Common;

use craft\web\Request;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Stripe\PaymentIntent;
use Twig\Error\Error as TwigError;

final class PaymentFieldTwig
{
    public const SETTING = 'allowAdvancedPaymentTwig';

    public static function supports(string $type): bool
    {
        return is_a($type, PaymentTwigFieldInterface::class, true);
    }

    public static function canChangeSetting(): bool
    {
        $request = \Craft::$app->request;

        return $request instanceof Request && AdvancedTwig::canChange($request);
    }

    public static function validateBuilder(PersistFormEvent $event): array
    {
        $fields = array_filter($event->getPayload()->layout->fields ?? [], static fn ($field): bool => isset($field->uid, $field->typeClass, $field->properties->{self::SETTING}) && self::supports($field->typeClass));
        if (!$fields) {
            return [];
        }

        $existing = $event->getFormId() ? FormFieldRecord::find()
            ->select(['uid', 'type', self::SETTING])
            ->where(['formId' => $event->getFormId(), 'uid' => array_column($fields, 'uid')])
            ->indexBy('uid')
            ->asArray()
            ->all() : [];
        $admin = self::canChangeSetting();
        $errors = [];
        foreach ($fields as $field) {
            $requested = $field->properties->{self::SETTING};
            $record = $existing[$field->uid] ?? null;
            $enabled = $record && $record['type'] === $field->typeClass && (bool) $record[self::SETTING];
            if (!\is_bool($requested) || (!$admin && $requested !== $enabled)) {
                $errors[$field->uid][self::SETTING] = [Freeform::t('Only admins can change advanced Twig for a payment field.')];
            }
        }

        return $errors;
    }

    public static function render(Form $form, PaymentTwigFieldInterface $field, IsolatedTwig $legacy, string $source, array $variables = [], ?string $fallback = ''): string
    {
        try {
            if ($field->allowsAdvancedPaymentTwig() && !BasicTwig::isBasic($source)) {
                return $legacy->render($source, ['form' => $form] + $variables);
            }
            if (!preg_match('/\{[{%#]/', $source)) {
                return $source;
            }

            return FormTemplateTwig::render($source, ['form' => $form] + self::publicVariables($variables));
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
