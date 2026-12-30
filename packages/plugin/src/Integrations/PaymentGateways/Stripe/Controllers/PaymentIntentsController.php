<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers;

use craft\helpers\UrlHelper;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Events\UpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCustomerService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripePriceService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use yii\base\Event;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class PaymentIntentsController extends BaseStripeController
{
    protected array|bool|int $allowAnonymous = true;

    public function __construct(
        $id,
        $module,
        $config,
        private IsolatedTwig $isolatedTwig,
        private StripeCustomerService $customerService,
        private StripePriceService $amountService,
        private PaymentStorageService $storageService,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionUpdateAmount(?string $paymentIntentId): Response
    {
        try {
            [$form, $integration, $field, $hash] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        if (!$paymentIntentId) {
            throw new NotFoundHttpException('Payment Intent not found');
        }

        try {
            $this->storageService->assertCanStore($form, $integration, 'Stripe');
            $amount = $this->amountService->getAmount($form, $field);
        } catch (\InvalidArgumentException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 400);
        }

        $stripe = $integration->getStripeClient();
        $scope = $this->checkoutScope($form, $integration, $field);
        $mutex = \Craft::$app->getMutex();
        $lock = StripeCheckoutService::lockName($paymentIntentId);
        if (!$mutex->acquire($lock, 5)) {
            return $this->asSerializedJson(['errors' => ['The payment is being updated. Please try again.']], 409);
        }

        try {
            $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId, ['expand' => ['invoice.subscription']]);
            if (!$this->hasCheckoutSecret($paymentIntent)) {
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
            $customerMetadata = StripeCheckoutService::CUSTOMER_METADATA;
            unset($metadata[$customerMetadata]);
            if (StripeCheckoutService::ownsCustomer($paymentIntent) && $subscription->customer === $paymentIntent->customer) {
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
            $mutex->release($lock);
        }
    }

    public function actionCreate(): Response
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

        $description = PaymentFieldTwig::render($form, $field, $this->isolatedTwig, $field->getDescription(), ['field' => $field], fallback: null);

        $type = $integration->getTypeDefinition();
        $shortName = $type->shortName;
        $id = $integration->getId();

        $url = 'freeform/integrations/payment-gateways/'.$shortName.'/'.$id;

        $metadataPayload = [
            'hash' => $hash,
            'form' => $form->getName(),
            'formLink' => UrlHelper::cpUrl('freeform/forms/'.$form->getId()),
            'fieldName' => $field->getLabel(),
            'integrationName' => $integration->getName(),
            'integrationLink' => UrlHelper::cpUrl($url),
        ];

        $event = new UpdateMetadataEvent($form, $integration, $metadataPayload);
        Event::trigger(Stripe::class, Stripe::EVENT_UPDATE_PAYMENT_METADATA, $event);

        $metadata = $event->getCompiledMetadata();
        $metadata['freeform_checkout'] = $this->checkoutScope($form, $integration, $field);
        unset($metadata['freeform_replacement']);
        if (isset($metadata['description'])) {
            $description = $metadata['description'];
            unset($metadata['description']);
        }

        $data = $integration->getMappedFieldValues($form);
        $customer = $this->customerService->getOrCreateCustomer(
            $integration,
            null,
            $data,
            $opts['idempotency_key'] ?? null,
        );
        $metadata[StripeCheckoutService::CUSTOMER_METADATA] = $customer->id;

        $content = ['customerId' => $customer->id];

        if (StripeField::PAYMENT_TYPE_SUBSCRIPTION === $field->getPaymentType()) {
            $price = $this->amountService->getPrice($field, $form, $integration);

            $subscription = $stripe
                ->subscriptions
                ->create(
                    [
                        'customer' => $customer->id,
                        'items' => [['price' => $price->id]],
                        'description' => $description,
                        'metadata' => $metadata,
                        'payment_behavior' => 'default_incomplete',
                        'payment_settings' => $this->getSubscriptionPaymentSettings($integration),
                        'expand' => ['latest_invoice.payment_intent'],
                    ],
                    $opts,
                )
            ;

            // Set the same metadata on the payment intent as well.
            $stripe
                ->paymentIntents
                ->update(
                    $subscription->latest_invoice->payment_intent->id,
                    ['metadata' => $metadata]
                )
            ;

            $id = $subscription->latest_invoice->payment_intent->id;
            $secret = $subscription->latest_invoice->payment_intent->client_secret;
        } else {
            $currency = $field->getCurrency();

            $paymentIntent = $stripe
                ->paymentIntents
                ->create(
                    array_filter([
                        'customer' => $customer->id,
                        'amount' => $amount,
                        'currency' => $currency,
                        // 'payment_method_types' => ['card', 'ideal', 'paypal'],
                        'payment_method_configuration' => $integration->getPaymentConfigurationId(),
                        'automatic_payment_methods' => [
                            'enabled' => true,
                        ],
                        'description' => $description,
                        'metadata' => $metadata,
                        'receipt_email' => $integration->isSendSuccessMail() ? $customer->email : null,
                    ]),
                    $opts
                )
            ;

            $id = $paymentIntent->id;
            $secret = $paymentIntent->client_secret;
        }

        $content['id'] = $id;
        $content['secret'] = $secret;

        return $this->asSerializedJson($content, 201);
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
}
