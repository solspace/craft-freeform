<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers;

use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCustomerService;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class StripeCustomerController extends BaseStripeController
{
    protected array|bool|int $allowAnonymous = true;

    public function __construct(
        $id,
        $module,
        $config,
        private StripeCustomerService $customerService,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionCustomer(string $paymentIntentId): Response
    {
        try {
            [$form, $integration, $field] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $stripe = $integration->getStripeClient();

        try {
            $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId);
            if (!$this->hasCheckoutSecret($paymentIntent)
                || ($paymentIntent->metadata->freeform_checkout ?? null) !== $this->checkoutScope($form, $integration, $field)
                || !$paymentIntent->customer
                || !\in_array($paymentIntent->status, [PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, PaymentIntent::STATUS_REQUIRES_CONFIRMATION], true)
            ) {
                return $this->asSerializedJson(['errors' => ['Payment checkout not found.']], 404);
            }
            if (!StripeCheckoutService::ownsCustomer($paymentIntent)) {
                // Older checkouts can finish without writing into a customer matched by email.
                return $this->asEmptyResponse(204);
            }

            $this->customerService->getOrCreateCustomer(
                $integration,
                $paymentIntent->customer,
                $integration->getMappedFieldValues($form),
            );
        } catch (InvalidRequestException $exception) {
            if ('resource_missing' === $exception->getStripeCode()) {
                return $this->asSerializedJson(['errors' => ['Payment checkout not found.']], 404);
            }

            $message = $exception->getMessage();
            if (str_starts_with($message, 'Invalid email')) {
                return $this->asEmptyResponse(200);
            }

            throw $exception;
        }

        return $this->asEmptyResponse(204);
    }
}
