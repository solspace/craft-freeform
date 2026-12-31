<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\StripeCustomerController;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutContext;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCustomerService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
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
            [$form, $integration, $field] = $this->resolvePaymentContext(
                $request,
                'FF-STRIPE-INTEGRATION',
                fieldGuard: static fn ($field): bool => $field instanceof StripeField,
                site: StripeCheckoutContext::requestedSite($request),
            );
            if (!$integration instanceof Stripe || $field->getIntegration()?->getId() !== $integration->getId()
                || !StripeCheckoutContext::isIntentId($paymentIntentId)) {
                throw new NotFoundHttpException('Payment checkout not found.');
            }
        } catch (NotFoundHttpException $exception) {
            return $this->serializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $stripe = $integration->getStripeClient();
        $mappedValues = $integration->getMappedFieldValues($form);

        try {
            $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId);
            if (!StripeCheckoutContext::matchesSecret($paymentIntent, $request->input('paymentIntentClientSecret'))
                || ($paymentIntent->metadata->freeform_checkout ?? null) !== StripeCheckoutContext::scope($form, $integration, $field)
                || !\in_array($paymentIntent->status, [PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, PaymentIntent::STATUS_REQUIRES_CONFIRMATION], true)) {
                return $this->serializedJson(['errors' => ['Payment checkout not found.']], 404);
            }
            if (!StripeCheckoutContext::ownsCustomer($paymentIntent)) {
                return $this->emptyJson(204);
            }

            $this->customerService->getOrCreateCustomer(
                $integration,
                $paymentIntent->customer,
                $mappedValues,
            );
        } catch (InvalidRequestException $exception) {
            if ('resource_missing' === $exception->getStripeCode()) {
                return $this->serializedJson(['errors' => ['Payment checkout not found.']], 404);
            }
            $message = $exception->getMessage();
            if (str_starts_with($message, 'Invalid email')) {
                return $this->emptyJson(200);
            }

            throw $exception;
        }

        return $this->emptyJson(204);
    }
}
