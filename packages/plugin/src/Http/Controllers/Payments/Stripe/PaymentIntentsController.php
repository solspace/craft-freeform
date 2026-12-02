<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use CraftCms\Cms\Support\Url;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Events\BeforeUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCustomerService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripePriceService;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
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

        $description = $this->isolatedTwig->render(
            $field->getDescription(),
            ['form' => $field->getForm(), 'field' => $field],
        );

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
        if (isset($metadata['description'])) {
            $description = $metadata['description'];
            unset($metadata['description']);
        }

        $data = $integration->getMappedFieldValues($form);
        $customer = $this->customerService->getOrCreateCustomer($integration, null, $data);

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
            [$form, $integration, $field] = $this->getRequestItems();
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
        $paymentIntent = $stripe->paymentIntents->retrieve(
            $paymentIntentId,
            ['expand' => ['invoice.subscription']]
        );

        if ($paymentIntent->invoice) {
            $price = $this->amountService->getPrice($field, $form, $integration);

            $subscription = $paymentIntent->invoice->subscription;
            $subscription->cancel();

            $paymentSettings = ['save_default_payment_method' => 'on_subscription'];

            $methodTypes = $integration->getSubscriptionPaymentMethodTypes();
            if ($methodTypes) {
                $paymentSettings['payment_method_types'] = $methodTypes;
            }

            $newSubscription = $stripe->subscriptions->create([
                'customer' => $subscription->customer,
                'description' => $subscription->description,
                'metadata' => $subscription->metadata->toArray(),
                'payment_behavior' => 'default_incomplete',
                'items' => [['price' => $price->id]],
                'payment_settings' => $paymentSettings,
                'expand' => ['latest_invoice.payment_intent'],
            ]);

            return $this->asSerializedJson([
                'id' => $newSubscription->latest_invoice->payment_intent->id,
                'client_secret' => $newSubscription->latest_invoice->payment_intent->client_secret,
                'amount' => $amount,
            ], 201);
        }

        $stripe->paymentIntents->update($paymentIntentId, ['amount' => $amount]);

        return $this->asSerializedJson(['amount' => $amount]);
    }

    /**
     * @return array{0: mixed, 1: mixed, 2: mixed, 3: string, 4: null|array}
     */
    protected function getRequestItems(?string $hash = null): array
    {
        return $this->resolvePaymentContext(
            $this->softRequest(),
            'FF-STRIPE-INTEGRATION',
            $hash,
        );
    }

    protected function asSerializedJson(mixed $content, ?int $status = null, ?array $context = null): Response
    {
        return $this->serializedJson($content, $status, $context);
    }

    private function softRequest(): Request
    {
        if ($this->request instanceof Request) {
            return $this->request;
        }

        return request();
    }
}
