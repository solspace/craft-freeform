<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\StripeCustomerController;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCustomerService;
use Stripe\Exception\InvalidRequestException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see StripeCustomerController}.
 *
 * Site: `POST freeform/payments/stripe/payment-intents/{paymentIntentId}/customers`.
 */
final class CustomerController
{
    use ResolvesPaymentIntegration;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly StripeCustomerService $customerService,
    ) {}

    public function customer(Request $request, string $paymentIntentId): Response
    {
        try {
            [$form, $integration] = $this->resolvePaymentContext(
                $request,
                'FF-STRIPE-INTEGRATION',
            );
        } catch (NotFoundHttpException $exception) {
            return $this->serializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $stripe = $integration->getStripeClient();
        $mappedValues = $integration->getMappedFieldValues($form);

        $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId);

        try {
            $this->customerService->getOrCreateCustomer(
                $integration,
                $paymentIntent->customer,
                $mappedValues,
            );
        } catch (InvalidRequestException $exception) {
            $message = $exception->getMessage();
            if (str_starts_with($message, 'Invalid email')) {
                return $this->emptyJson(200);
            }

            throw $exception;
        }

        return $this->emptyJson(204);
    }
}
