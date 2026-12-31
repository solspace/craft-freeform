<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Solspace\Freeform\Bundles\Form\Context\Session\Bag\SessionBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentStorageService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Records\SavedFormRecord;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class StripeCheckoutService
{
    private const PREFIX = 'stripe-checkpoint-v2:';
    private const V5_PREFIX = 'stripe-checkpoint-v1:';

    public function __construct(
        private StripePriceService $prices,
        private PaymentStorageService $storage,
    ) {}

    // A null result means the unpaid checkout terms need refreshing.
    public function save(Form $form, StripeField $field, string $intentId, string $clientSecret): ?SavedFormRecord
    {
        $integration = $field->getIntegration();
        if (!$integration || !StripeCheckoutContext::isIntentId($intentId)) {
            throw new NotFoundHttpException('Payment checkout not found.');
        }

        try {
            $this->storage->assertCanStore($form, $integration, 'Stripe');
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        $lock = Cache::lock(StripeCheckoutContext::lockName($intentId), 120);
        if (!$lock->get()) {
            throw new ConflictHttpException('The payment is being updated. Please try again.');
        }

        try {
            $intent = $integration->getStripeClient()->paymentIntents->retrieve($intentId, ['expand' => ['invoice.subscription']]);
            $scope = StripeCheckoutContext::scope($form, $integration, $field);
            if (($intent->metadata->hash ?? null) !== HashHelper::hash([$form->getId(), $integration->getId(), $field->getId()])
                || ($intent->metadata->freeform_checkout ?? $scope) !== $scope
                || !StripeCheckoutContext::matchesSecret($intent, $clientSecret)
            ) {
                throw new NotFoundHttpException('Payment checkout not found.');
            }

            if (PaymentIntent::STATUS_CANCELED === $intent->status) {
                return null;
            }

            if (!\in_array($intent->status, [PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD, PaymentIntent::STATUS_REQUIRES_CONFIRMATION], true)) {
                throw new ConflictHttpException('The payment has already started. Check its status before trying again.');
            }

            try {
                $terms = $this->formTerms($form, $field);
            } catch (\InvalidArgumentException $exception) {
                throw new BadRequestHttpException($exception->getMessage(), $exception);
            }
            $terms['collect'] = $intent->invoice?->amount_remaining ?? $terms['price'];
            $terms['invoice'] = $intent->invoice?->id;
            if (!$this->matches($intent, $terms)) {
                return null;
            }

            $bag = new SessionBag($form->getId(), $form->getProperties()->toArray(), $form->getAttributes()->toArray());
            $data = json_encode(['scope' => $scope, 'intent' => $intentId, 'terms' => $terms, 'form' => $bag], \JSON_THROW_ON_ERROR);
            $record = SavedFormRecord::findOne(['token' => $intentId, 'formId' => $form->getId()]) ?? new SavedFormRecord();
            $record->formId = $form->getId();
            $record->token = $intentId;
            session()->start();
            $record->sessionId = session()->getId();
            $record->payload = self::PREFIX.Crypt::encryptString($data);
            if (!$record->save()) {
                throw new HttpException(500, 'Unable to save the payment checkpoint.');
            }

            return $record;
        } catch (InvalidRequestException $exception) {
            if ('resource_missing' === $exception->getStripeCode()) {
                throw new NotFoundHttpException('Payment checkout not found.');
            }

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    public function load(Form $form, Stripe $integration, StripeField $field, PaymentIntent $intent, SavedFormRecord $record): bool
    {
        $scope = StripeCheckoutContext::scope($form, $integration, $field);
        if ($record->token !== $intent->id || (int) $record->formId !== $form->getId()
            || ($intent->metadata->hash ?? null) !== HashHelper::hash([$form->getId(), $integration->getId(), $field->getId()])
            || ($intent->metadata->freeform_checkout ?? $scope) !== $scope) {
            return false;
        }

        $payload = $record->payload;
        if (str_starts_with($payload, self::PREFIX) || str_starts_with($payload, self::V5_PREFIX)) {
            try {
                if (str_starts_with($payload, self::PREFIX)) {
                    $plain = Crypt::decryptString(substr($payload, \strlen(self::PREFIX)));
                } else {
                    $key = SecurityHelper::getSecurityKey();
                    $encoded = base64_decode(substr($payload, \strlen(self::V5_PREFIX)), true);
                    $plain = $key && false !== $encoded
                        ? SecurityHelper::decryptByKey($encoded, $key, self::V5_PREFIX)
                        : false;
                }
                $stored = false !== $plain ? json_decode($plain, true, flags: \JSON_THROW_ON_ERROR) : null;
            } catch (DecryptException|\JsonException) {
                return false;
            }
            if (($stored['scope'] ?? null) !== $scope || ($stored['intent'] ?? null) !== $intent->id
                || !\is_array($stored['form'] ?? null) || !\is_array($stored['terms'] ?? null)
                || !$this->matches($intent, $stored['terms'])) {
                return false;
            }
            $form->quickLoad($stored['form']);

            return true;
        }

        // Pre-upgrade checkouts have no price snapshot. Verify them against the
        // saved form values and the currently configured price before fulfilling them.
        if (!$intent->client_secret) {
            return false;
        }

        $decoded = EncryptionHelper::decryptByKey($intent->client_secret, $payload);
        $stored = $decoded ? json_decode($decoded, true) : null;
        if (!\is_array($stored) || ($stored['formId'] ?? null) !== $form->getId()) {
            return false;
        }
        $form->quickLoad($stored);

        try {
            $terms = $this->formTerms($form, $field);
        } catch (\InvalidArgumentException|\TypeError) {
            return false;
        }
        $terms['collect'] = $intent->invoice?->amount_due ?? $terms['price'];
        $terms['invoice'] = $intent->invoice?->id;

        return $this->matches($intent, $terms);
    }

    private function formTerms(Form $form, StripeField $field): array
    {
        $subscription = StripeField::PAYMENT_TYPE_SUBSCRIPTION === $field->getPaymentType();

        return [
            'price' => $this->prices->getAmount($form, $field),
            'currency' => strtolower($field->getCurrency()),
            'interval' => $subscription ? $this->prices->getInterval($form, $field) : null,
            'intervalCount' => $subscription ? $this->prices->getIntervalCount($form, $field) : null,
        ];
    }

    private function matches(PaymentIntent $intent, array $terms): bool
    {
        if ($terms['collect'] <= 0
            || $intent->currency !== $terms['currency']
            || $intent->amount !== $terms['collect']
            || (PaymentIntent::STATUS_SUCCEEDED === $intent->status && $intent->amount_received !== $terms['collect'])
        ) {
            return false;
        }

        $invoice = $intent->invoice;
        if (null === $terms['interval']) {
            return null === $invoice;
        }

        $items = $invoice?->subscription?->items;
        $item = $items->data[0] ?? null;
        $price = $item?->price;

        // The first invoice may reflect Stripe credits or discounts. Verify
        // both the amount due at checkout and the configured recurring price.
        return $invoice
            && $invoice->id === $terms['invoice']
            && 'subscription_create' === $invoice->billing_reason
            && ($invoice->payment_intent->id ?? $invoice->payment_intent) === $intent->id
            && $invoice->currency === $terms['currency']
            && $invoice->subtotal === $terms['price']
            && 1 === \count($items->data ?? [])
            && false === $items->has_more
            && 1 === $item?->quantity
            && $price?->unit_amount === $terms['price']
            && $price?->currency === $terms['currency']
            && $price?->recurring?->interval === $terms['interval']
            && $price?->recurring?->interval_count === $terms['intervalCount'];
    }
}
