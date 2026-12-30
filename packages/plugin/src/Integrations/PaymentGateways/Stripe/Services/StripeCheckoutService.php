<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services;

use Solspace\Freeform\Bundles\Form\Context\Session\Bag\SessionBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Records\SavedFormRecord;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\NotFoundHttpException;
use yii\web\ServerErrorHttpException;

class StripeCheckoutService
{
    public const PREFIX = 'stripe-checkpoint-v1:';
    public const CUSTOMER_METADATA = 'freeform_checkout_customer';

    public function __construct(private StripePriceService $prices) {}

    public static function lockName(string $intentId): string
    {
        return 'freeform-stripe-checkout:'.$intentId;
    }

    public static function ownsCustomer(PaymentIntent $intent): bool
    {
        return \is_string($intent->customer)
            && '' !== $intent->customer
            && ($intent->metadata->{self::CUSTOMER_METADATA} ?? null) === $intent->customer;
    }

    public static function scope(Form $form, Stripe $integration, StripeField $field): string
    {
        return implode(':', [
            $form->getId(),
            $form->getSiteId() ?? \Craft::$app->getSites()->getCurrentSite()->id,
            $integration->getId(),
            $field->getId(),
        ]);
    }

    // A null result means the payment is unpaid and its terms need refreshing.
    public function save(Form $form, StripeField $field, string $intentId, ?string $clientSecret): ?SavedFormRecord
    {
        $integration = $field->getIntegration();
        if (!$integration || !str_starts_with($intentId, 'pi_')) {
            throw new NotFoundHttpException('Payment checkout not found.');
        }

        $session = \Craft::$app->getSession();
        $session->open();
        $mutex = \Craft::$app->getMutex();
        $lock = self::lockName($intentId);
        if (!$mutex->acquire($lock, 5)) {
            throw new ConflictHttpException('The payment is being updated. Please try again.');
        }

        try {
            $intent = $integration->getStripeClient()->paymentIntents->retrieve($intentId, ['expand' => ['invoice.subscription']]);
            $scope = self::scope($form, $integration, $field);
            if (($intent->metadata->hash ?? null) !== HashHelper::hash([$form->getId(), $integration->getId(), $field->getId()])
                || ($intent->metadata->freeform_checkout ?? $scope) !== $scope
                || !$intent->client_secret
                || (null !== $clientSecret && !hash_equals($intent->client_secret, $clientSecret))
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
                throw new BadRequestHttpException($exception->getMessage(), 0, $exception);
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
            $record->sessionId = $session->getId();
            $record->payload = self::PREFIX.base64_encode(\Craft::$app->getSecurity()->encryptByKey($data, null, self::PREFIX));
            if (!$record->save()) {
                throw new ServerErrorHttpException('Unable to save the payment checkpoint.');
            }

            return $record;
        } catch (InvalidRequestException $exception) {
            if ('resource_missing' === $exception->getStripeCode()) {
                throw new NotFoundHttpException('Payment checkout not found.');
            }

            throw $exception;
        } finally {
            $mutex->release($lock);
        }
    }

    public function load(Form $form, Stripe $integration, StripeField $field, PaymentIntent $intent, SavedFormRecord $record): bool
    {
        $scope = self::scope($form, $integration, $field);
        if (($intent->metadata->freeform_checkout ?? $scope) !== $scope) {
            return false;
        }

        $security = \Craft::$app->getSecurity();
        $payload = $record->payload;
        if (str_starts_with($payload, self::PREFIX)) {
            $decoded = $security->decryptByKey(base64_decode(substr($payload, \strlen(self::PREFIX))), null, self::PREFIX);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (!\is_array($stored) || $stored['scope'] !== $scope || $stored['intent'] !== $intent->id || !$this->matches($intent, $stored['terms'])) {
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

        $decoded = $security->decryptByKey(base64_decode($payload), $intent->client_secret);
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
            && $invoice->payment_intent === $intent->id
            && $invoice->currency === $terms['currency']
            && $invoice->subtotal === $terms['price']
            && 1 === \count($items->data ?? [])
            && !$items->has_more
            && 1 === $item?->quantity
            && $price?->unit_amount === $terms['price']
            && $price?->currency === $terms['currency']
            && $price?->recurring?->interval === $terms['interval']
            && $price?->recurring?->interval_count === $terms['intervalCount'];
    }
}
