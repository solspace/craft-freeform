<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Square\Services;

use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Fields\SquareField;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Square;

class SquarePaymentService
{
    public function __construct(
        private IntegrationClientProvider $clientProvider,
        private SquarePriceService $priceService,
    ) {}

    public static function getReference(Form $form, SquareField $field): string
    {
        return 'freeform-'.substr(hash('sha256', $form->getUid().'|'.$field->getUid()), 0, 31);
    }

    public function verify(Form $form, Square $integration, SquareField $field, string $paymentId): array
    {
        $client = $this->clientProvider->getAuthorizedClient($integration);
        $response = $client->get('/v2/payments/'.rawurlencode($paymentId), ['allow_redirects' => false]);
        $payment = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR)['payment'] ?? [];
        $amount = $this->priceService->getAmount($form, $field);
        $currency = strtoupper($field->getCurrency());

        if (
            ($payment['id'] ?? null) !== $paymentId
            || 'COMPLETED' !== ($payment['status'] ?? null)
            || ($payment['reference_id'] ?? null) !== self::getReference($form, $field)
            || ($payment['location_id'] ?? null) !== $integration->getLocationId()
            || ($payment['amount_money']['amount'] ?? null) !== $amount
            || ($payment['amount_money']['currency'] ?? null) !== $currency
            || 0 !== ($payment['refunded_money']['amount'] ?? 0)
        ) {
            throw new \InvalidArgumentException('Unable to verify the Square payment. If you see a charge, contact the site owner before trying again.');
        }

        return $payment;
    }
}
