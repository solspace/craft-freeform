<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\StripeWebhookController;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCallbackService;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutContext;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Solspace\Freeform\Records\SavedFormRecord;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\Webhook;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see StripeWebhookController}.
 *
 * Site: `POST|GET freeform/payments/stripe/webhook` (CSRF excluded).
 */
final class WebhookController
{
    use ResolvesPaymentIntegration;
    use RespondsWithSerializedJson;

    private const SUPPORTED_EVENTS = [
        Event::PAYMENT_INTENT_CANCELED,
        Event::PAYMENT_INTENT_PAYMENT_FAILED,
        Event::PAYMENT_INTENT_SUCCEEDED,
    ];

    private LoggerInterface $logger;

    public function __construct(
        private readonly StripeCallbackService $callbackService,
        IntegrationLoggerProvider $loggerProvider,
    ) {
        $this->logger = $loggerProvider->getLogger(Stripe::class);
    }

    public function webhooks(Request $request): Response
    {
        $payload = $request->getContent();
        $json = json_decode($payload, false);
        $header = $request->header('Stripe-Signature') ?? $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? null;

        $this->logger->debug('Received a Stripe Webhook', json_decode($payload, true) ?? []);

        if (!$json || !$header) {
            $this->logger->warning('Stripe Webhook missing JSON or Stripe Signature', [
                'json' => $json,
                'header' => $header,
            ]);

            return $this->emptyJson(400);
        }

        if (!\in_array($json->type, self::SUPPORTED_EVENTS, true)) {
            $this->logger->warning('Received unsupported Stripe event in Webhook', ['type' => $json->type]);

            return $this->emptyJson(200);
        }

        $hash = $json->data->object->subscription_details->metadata->hash
            ?? $json->data->object->metadata->hash
            ?? null;

        if (!$hash) {
            $this->logger->debug('Ignoring Stripe Webhook that does not contain a Freeform hash', [
                'type' => $json->type,
                'json' => $json,
            ]);

            return $this->emptyJson(200);
        }

        try {
            [, $integration] = $this->resolvePaymentContext(
                $request,
                'FF-STRIPE-INTEGRATION',
                $hash,
                false,
                fieldGuard: static fn ($field): bool => $field instanceof StripeField,
            );
            if (!$integration instanceof Stripe) {
                return $this->emptyJson(200);
            }
        } catch (NotFoundHttpException) {
            return $this->emptyJson(200);
        }

        $secret = $integration->getWebhookSecret();

        try {
            $event = Webhook::constructEvent($payload, $header, $secret);
        } catch (\UnexpectedValueException $e) {
            $this->logger->error('Stripe Webhook error', ['error' => $e->getMessage()]);

            return $this->serializedJson(['error' => $e->getMessage()], 400);
        } catch (SignatureVerificationException $e) {
            $this->logger->error('Stripe Webhook Signature error', ['error' => $e->getMessage()]);

            return $this->emptyJson(401);
        }

        $this->logger->info('Handling Stripe Webhook', ['type' => $event->type, 'id' => $event->id]);

        return match ($event?->type) {
            Event::PAYMENT_INTENT_CANCELED,
            Event::PAYMENT_INTENT_PAYMENT_FAILED,
            Event::PAYMENT_INTENT_SUCCEEDED => $this->handlePaymentIntent($request, $event),
            default => $this->emptyJson(200),
        };
    }

    private function handlePaymentIntent(Request $request, Event $event): Response
    {
        /** @var PaymentIntent $paymentIntent */
        $paymentIntent = $event->data->object;

        $hash = $paymentIntent->metadata->hash ?? null;

        if (!$hash) {
            $this->logger->debug('Ignoring Stripe Webhook that does not contain a Freeform hash', [
                'event' => $event,
            ]);

            return $this->emptyJson(200);
        }

        try {
            [$form, $integration, $field] = $this->resolvePaymentContext(
                $request,
                'FF-STRIPE-INTEGRATION',
                $hash,
                false,
                fieldGuard: static fn ($field): bool => $field instanceof StripeField,
                site: StripeCheckoutContext::paymentSite($paymentIntent),
            );
            if (!$integration instanceof Stripe || $field->getIntegration()?->getId() !== $integration->getId()) {
                return $this->emptyJson(200);
            }
        } catch (NotFoundHttpException $exception) {
            $this->logger->error('Stripe Webhook not related to Freeform', ['error' => $exception->getMessage()]);

            return $this->emptyJson(200);
        }

        $savedForm = SavedFormRecord::findOne([
            'token' => $paymentIntent->id,
            'formId' => $form->getId(),
        ]);

        $this->callbackService->handleSavedForm(
            $form,
            $integration,
            $field,
            $paymentIntent,
            $savedForm,
        );

        return $this->emptyJson(200);
    }
}
