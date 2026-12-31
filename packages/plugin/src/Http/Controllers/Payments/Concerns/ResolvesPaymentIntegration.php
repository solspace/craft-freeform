<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Concerns;

use Illuminate\Http\Request;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared payment hash → form / integration / field resolution.
 *
 * Mirrors Yii `BaseStripeController` / `BasePayPalController` / Square / Mollie `getRequestItems()`.
 */
trait ResolvesPaymentIntegration
{
    /**
     * @return array{0: Form, 1: object, 2: object, 3: string, 4: null|array}
     */
    protected function resolvePaymentContext(
        Request $request,
        string $headerName,
        ?string $hash = null,
        bool $handleFormRequest = true,
        ?callable $fieldGuard = null,
        ?callable $integrationFilter = null,
        ?string $site = null,
    ): array {
        $logger = Freeform::getInstance()->logger->getLogger('payments');

        if (!$hash) {
            $hash = $request->header($headerName);
            if (!$hash) {
                $hash = $request->query('integration') ?? $request->input('integration');
            }
        }

        if (!$hash || !\is_string($hash)) {
            $logger->warning('Did not find integration hash in the request.');

            throw new NotFoundHttpException('Integration not found');
        }

        $ids = HashHelper::decodeMultiple($hash);

        $formId = $ids[0] ?? 0;
        $integrationId = $ids[1] ?? 0;
        $fieldId = $ids[2] ?? 0;

        $form = Freeform::getInstance()->forms->getFormById($formId, $site);
        if (!$form) {
            $logger->warning('Could not find Form from the request', ['formId' => $formId]);

            throw new NotFoundHttpException('Form not found');
        }

        $form->disableFunctionality(['captchas']);

        if ($handleFormRequest) {
            $form->handleRequest($request, true);
        }

        $this->applyPostedFieldValues($form, $request);

        $integrations = Freeform::getInstance()->integrations->getForForm($form, Type::TYPE_PAYMENT_GATEWAYS);
        $integration = null;
        foreach ($integrations as $candidate) {
            if ($candidate->getId() === $integrationId) {
                $integration = $candidate;

                break;
            }
        }

        if (null === $integration && null !== $integrationFilter) {
            $integration = Freeform::getInstance()->integrations->getFirstForForm(
                $form,
                Type::TYPE_PAYMENT_GATEWAYS,
                true,
                filter: $integrationFilter,
            );
        }

        if (null === $integration) {
            $logger->warning('Could not find Integration from the request', ['integrationId' => $integrationId]);

            throw new NotFoundHttpException('Integration not found');
        }

        $field = $form->getLayout()->getFields()->get($fieldId);
        if (null === $field || (null !== $fieldGuard && !$fieldGuard($field))) {
            $logger->warning('Could not find payment Form Field from the request', ['fieldId' => $fieldId]);

            throw new NotFoundHttpException('Field Not Found');
        }

        $opts = null;
        $idempotencyKey = $request->input('idempotencyKey');
        if ($idempotencyKey) {
            $opts = ['idempotency_key' => $idempotencyKey];
        }

        return [$form, $integration, $field, $hash, $opts];
    }

    protected function applyPostedFieldValues(Form $form, Request $request): void
    {
        $values = [];
        $body = $request->all();
        if (\is_array($body['values'] ?? null)) {
            $values = $body['values'];
        } else {
            $raw = json_decode($request->getContent() ?: '', true);
            if (\is_array($raw['values'] ?? null)) {
                $values = $raw['values'];
            } else {
                foreach ($form->getLayout()->getFields() as $formField) {
                    $handle = $formField->getHandle();
                    if (!$handle) {
                        continue;
                    }

                    if ($request->has($handle)) {
                        $values[$handle] = $request->input($handle);
                    }
                }
            }
        }

        foreach ($values as $handle => $value) {
            if (!\is_string($handle) || '' === $handle) {
                continue;
            }

            $formField = $form->get($handle);
            if ($formField) {
                $formField->setValue($value);
            }
        }
    }
}
