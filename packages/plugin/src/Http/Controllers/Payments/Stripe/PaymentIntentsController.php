<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use CraftCms\Cms\Support\Url;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Events\BeforeUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutContext;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCustomerService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripePriceService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\PaymentIntentsController}.
 *
 * Site: `POST freeform/payments/stripe/payment-intents` (+ amount update).
 */
class PaymentIntentsController
{
    use ResolvesPaymentIntegration;
    use RespondsWithSerializedJson;

    /** @deprecated test/compat surface for legacy Yii `$controller->request` stubs */
    public mixed $request = null;

    public function __construct(
        private readonly StripeCustomerService $customerService,
        private readonly StripePriceService $amountService,
        private readonly PaymentStorageService $storageService,
        private readonly IsolatedTwig $isolatedTwig,
    ) {}

    public function actionCreate(): Response
    {
        return $this->create($this->softRequest());
    }

    public function actionUpdateAmount(?string $paymentIntentId = null): Response
    {
        return $this->updateAmount($this->softRequest(), (string) $paymentIntentId);
    }

    public function create(Request $request): Response
    {
        try {
            [$form, $integration, $field, $hash, $opts] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        try {
            $this->storageService->assertCanStore($form, $integration, 'Stripe');
            $amount = $this->amountService->getAmount($form, $field);
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        }

        $stripe = $integration->getStripeClient();

        $description = PaymentFieldTwig::render($form, $field, $this->isolatedTwig, $field->getDescription(), ['field' => $field]);

        $type = $integration->getTypeDefinition();
        $shortName = $type->shortName;
        $id = $integration->getId();

        $url = 'freeform/integrations/payment-gateways/'.$shortName.'/'.$id;

        $metadataPayload = [
            'hash' => $hash,
            'form' => $form->getName(),
            'formLink' => Url::cpUrl('freeform/forms/'.$form->getId()),
            'fieldName' => $field->getLabel(),
            'integrationName' => $integration->getName(),
            'integrationLink' => Url::cpUrl($url),
        ];

        $event = app(FreeformDispatcher::class)->dispatch(
            new BeforeUpdateMetadataEvent($form, $integration, $metadataPayload)
        );

        $metadata = $event->getCompiledMetadata();
        $metadata['hash'] = $hash;
        $metadata['freeform_checkout'] = StripeCheckoutContext::scope($form, $integration, $field);
        unset($metadata['freeform_replacement']);
        if (isset($metadata['description'])) {
            $description = $metadata['description'];
            unset($metadata['description']);
        }

        $data = $integration->getMappedFieldValues($form);
        $customer = $this->customerService->getOrCreateCustomer($integration, null, $data, $opts['idempotency_key'] ?? null);
        $metadata[StripeCheckoutContext::CUSTOMER_METADATA] = $customer->id;

        $content = ['customerId' => $customer->id];

        if (StripeField::PAYMENT_TYPE_SUBSCRIPTION === $field->getPaymentType()) {
            $price = $this->amountService->getPrice($field, $form, $integration);

            $paymentSettings = ['save_default_payment_method' => 'on_subscription'];

            $methodTypes = $integration->getSubscriptionPaymentMethodTypes();
            if ($methodTypes) {
                $paymentSettings['payment_method_types'] = $methodTypes;
            }

            $subscription = $stripe->subscriptions->create(
                [
                    'customer' => $customer->id,
                    'items' => [['price' => $price->id]],
                    'description' => $description,
                    'metadata' => $metadata,
                    'payment_behavior' => 'default_incomplete',
                    'payment_settings' => $paymentSettings,
                    'expand' => ['latest_invoice.payment_intent'],
                ],
                $opts,
            );

            $stripe->paymentIntents->update(
                $subscription->latest_invoice->payment_intent->id,
                ['metadata' => $metadata]
            );

            $id = $subscription->latest_invoice->payment_intent->id;
            $secret = $subscription->latest_invoice->payment_intent->client_secret;
        } else {
            $paymentIntent = $stripe->paymentIntents->create(
                array_filter([
                    'customer' => $customer->id,
                    'amount' => $amount,
                    'currency' => $field->getCurrency(),
                    'payment_method_configuration' => $integration->getPaymentConfigurationId(),
                    'automatic_payment_methods' => ['enabled' => true],
                    'description' => $description,
                    'metadata' => $metadata,
                    'receipt_email' => $integration->isSendSuccessMail() ? $customer->email : null,
                ]),
                $opts
            );

            $id = $paymentIntent->id;
            $secret = $paymentIntent->client_secret;
        }

        $content['id'] = $id;
        $content['secret'] = $secret;

        return $this->asSerializedJson($content, 201);
    }

    public function updateAmount(Request $request, string $paymentIntentId): Response
    {
        try {
            [$form, $integration, $field, $hash] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        if (!StripeCheckoutContext::isIntentId($paymentIntentId)) {
            throw new NotFoundHttpException('Payment Intent not found');
        }

        try {
            $this->storageService->assertCanStore($form, $integration, 'Stripe');
            $amount = $this->amountService->getAmount($form, $field);
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        }

        $stripe = $integration->getStripeClient();
        $scope = StripeCheckoutContext::scope($form, $integration, $field);
        $lock = Cache::lock(StripeCheckoutContext::lockName($paymentIntentId), 120);
        if (!$lock->get()) {
            return $this->asSerializedJson(['errors' => ['The payment is being updated. Please try again.']], 409);
        }

        try {
            $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId, ['expand' => ['invoice.subscription']]);
            if (!StripeCheckoutContext::matchesSecret($paymentIntent, $request->input('paymentIntentClientSecret'))) {
                return $this->asSerializedJson(['errors' => ['Payment checkout not found.']], 404);
            }

            $editable = \in_array($paymentIntent->status, [
                PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
                PaymentIntent::STATUS_REQUIRES_CONFIRMATION,
            ], true);
            $invoice = $paymentIntent->invoice;
            $subscription = $invoice->subscription ?? null;
            $initialInvoice = $subscription
                && 'subscription_create' === $invoice->billing_reason
                && $subscription->latest_invoice === $invoice->id;

            if (($paymentIntent->metadata->freeform_checkout ?? null) !== $scope) {
                // An unpaid checkout opened before the upgrade can be restarted.
                if (!isset($paymentIntent->metadata->freeform_checkout)
                    && ($paymentIntent->metadata->hash ?? null) === $hash
                    && $editable
                    && (!$invoice || ($initialInvoice && 'incomplete' === $subscription->status))
                ) {
                    return $this->asSerializedJson(['restart' => true], 409);
                }

                return $this->asSerializedJson(['errors' => ['Payment checkout not found.']], 404);
            }

            if ($initialInvoice && ($replacementId = $paymentIntent->metadata->freeform_replacement ?? null)) {
                $replacement = $stripe->paymentIntents->retrieve($replacementId);
                if (($replacement->metadata->freeform_checkout ?? null) === $scope
                    && $replacement->customer === $paymentIntent->customer
                    && ('void' === $invoice->status || ($editable && 'incomplete' === $subscription->status && 'open' === $invoice->status))
                ) {
                    if ('open' === $invoice->status) {
                        $stripe->invoices->voidInvoice($invoice->id);
                    }

                    return $this->replacementResponse($replacement, recovered: true);
                }
            }

            if (PaymentIntent::STATUS_CANCELED === $paymentIntent->status
                && (!$invoice || ($initialInvoice && \in_array($subscription->status, ['canceled', 'incomplete_expired'], true)))
            ) {
                return $this->asSerializedJson(['restart' => true], 409);
            }

            if (!$editable || ($invoice && (!$initialInvoice || 'incomplete' !== $subscription->status || 'open' !== $invoice->status))) {
                return $this->asSerializedJson(['errors' => ['This payment can no longer be changed. Check its status before trying again.']], 409);
            }

            $subscriptionRequested = StripeField::PAYMENT_TYPE_SUBSCRIPTION === $field->getPaymentType();
            if ($paymentIntent->currency !== strtolower($field->getCurrency()) || $subscriptionRequested !== (bool) $invoice) {
                if ($invoice) {
                    $stripe->invoices->voidInvoice($invoice->id);
                } else {
                    $stripe->paymentIntents->cancel($paymentIntent->id);
                }

                return $this->asSerializedJson(['restart' => true], 409);
            }

            if (!$invoice) {
                if ($paymentIntent->amount !== $amount) {
                    $stripe->paymentIntents->update($paymentIntentId, ['amount' => $amount]);
                }

                return $this->asSerializedJson(['amount' => $amount]);
            }

            $currentPrice = $subscription->items->data[0]->price ?? null;
            if ($currentPrice
                && $currentPrice->unit_amount === $amount
                && $currentPrice->recurring->interval === $this->amountService->getInterval($form, $field)
                && $currentPrice->recurring->interval_count === $this->amountService->getIntervalCount($form, $field)
            ) {
                return $this->asSerializedJson(['amount' => $amount]);
            }

            $price = $this->amountService->getPrice($field, $form, $integration);
            $metadata = $subscription->metadata->toArray();
            // Only the original payment can authorize customer updates on its replacement.
            $customerMetadata = StripeCheckoutContext::CUSTOMER_METADATA;
            unset($metadata[$customerMetadata]);
            if (StripeCheckoutContext::ownsCustomer($paymentIntent) && $subscription->customer === $paymentIntent->customer) {
                $metadata[$customerMetadata] = $paymentIntent->customer;
            }
            $newSubscription = $stripe->subscriptions->create(
                [
                    'customer' => $subscription->customer,
                    'description' => $subscription->description,
                    'metadata' => $metadata,
                    'payment_behavior' => 'default_incomplete',
                    'items' => [['price' => $price->id]],
                    'payment_settings' => $this->getSubscriptionPaymentSettings($integration),
                    'expand' => ['latest_invoice.payment_intent'],
                ],
                ['idempotency_key' => 'freeform-replace-'.$paymentIntentId.'-'.$price->id],
            );
            $replacement = $stripe->paymentIntents->update(
                $newSubscription->latest_invoice->payment_intent->id,
                ['metadata' => $metadata],
            );
            $stripe->paymentIntents->update($paymentIntentId, ['metadata' => ['freeform_replacement' => $replacement->id]]);

            // Voiding the unpaid invoice cancels its intent. Stripe refuses this if the invoice has already been paid.
            $stripe->invoices->voidInvoice($invoice->id);

            return $this->replacementResponse($replacement);
        } catch (InvalidRequestException $exception) {
            if ('resource_missing' === $exception->getStripeCode()) {
                return $this->asSerializedJson(['errors' => ['Payment checkout not found.']], 404);
            }

            return $this->asSerializedJson(['errors' => ['Could not update the payment. Check its status and try again.']], 409);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{0: mixed, 1: mixed, 2: mixed, 3: string, 4: null|array}
     */
    protected function getRequestItems(?string $hash = null): array
    {
        $context = $this->resolvePaymentContext(
            $this->softRequest(),
            'FF-STRIPE-INTEGRATION',
            $hash,
            fieldGuard: static fn ($field): bool => $field instanceof StripeField,
            site: StripeCheckoutContext::requestedSite($this->softRequest()),
        );
        if (!$context[1] instanceof Stripe || $context[2]->getIntegration()?->getId() !== $context[1]->getId()) {
            throw new NotFoundHttpException('Stripe integration not found');
        }

        return $context;
    }

    protected function asSerializedJson(mixed $content, ?int $status = null, ?array $context = null): Response
    {
        return $this->serializedJson($content, $status, $context);
    }

    private function replacementResponse(PaymentIntent $intent, bool $recovered = false): Response
    {
        return $this->asSerializedJson([
            'id' => $intent->id,
            'client_secret' => $intent->client_secret,
            'amount' => $intent->amount,
            'recovered' => $recovered,
        ], 201);
    }

    private function getSubscriptionPaymentSettings(Stripe $integration): array
    {
        $settings = ['save_default_payment_method' => 'on_subscription'];
        $methodTypes = $integration->getSubscriptionPaymentMethodTypes();
        if ($methodTypes) {
            $settings['payment_method_types'] = $methodTypes;
        }

        return $settings;
    }

    private function softRequest(): Request
    {
        if ($this->request instanceof Request) {
            return $this->request;
        }

        return request();
    }
}
