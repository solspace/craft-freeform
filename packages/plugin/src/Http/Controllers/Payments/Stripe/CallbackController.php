<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Payments\Concerns\ResolvesPaymentIntegration;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCallbackService;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Records\SavedFormRecord;
use Stripe\PaymentIntent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\CallbackController}.
 *
 * Site: `GET freeform/payments/stripe/callback`.
 */
final class CallbackController
{
    use ResolvesPaymentIntegration;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly IsolatedTwig $isolatedTwig,
        private readonly StripeCallbackService $callbackService,
    ) {}

    public function callback(Request $request): RedirectResponse|Response
    {
        try {
            [$form, $integration, $field] = $this->resolvePaymentContext(
                $request,
                'FF-STRIPE-INTEGRATION',
            );
        } catch (NotFoundHttpException $exception) {
            return $this->serializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $token = $request->query('stripe_token') ?? $request->input('stripe_token');
        $paymentIntentId = $request->query('payment_intent') ?? $request->input('payment_intent');

        if (!$token) {
            throw new NotFoundHttpException('Stripe Token not found');
        }

        if (!$paymentIntentId) {
            throw new NotFoundHttpException('Payment Intent not found');
        }

        $paymentIntent = $integration->getStripeClient()
            ->paymentIntents
            ->retrieve(
                $paymentIntentId,
                ['expand' => ['payment_method', 'invoice.subscription']],
            )
        ;

        $savedForm = SavedFormRecord::findOne([
            'token' => $paymentIntent->id,
            'formId' => $form->getId(),
        ]);

        if (PaymentIntent::STATUS_SUCCEEDED !== $paymentIntent->status && $integration->isSuppressOnFail()) {
            $form->disableFunctionality(['notifications', 'api']);
        }

        $this->callbackService->handleSavedForm(
            $form,
            $integration,
            $field,
            $paymentIntent,
            $savedForm,
        );

        $defaultUrl = $form->getSettings()->getBehavior()->returnUrl;
        $successUrl = $field->getRedirectSuccess() ?: $defaultUrl;
        $failedUrl = $field->getRedirectFailed() ?: $defaultUrl;

        if (PaymentIntent::STATUS_SUCCEEDED === $paymentIntent->status) {
            return redirect()->away(
                $this->isolatedTwig->render($successUrl, [
                    'form' => $form,
                    'submission' => $form->getSubmission(),
                    'paymentIntent' => $paymentIntent,
                ])
            );
        }

        return redirect()->away(
            $this->isolatedTwig->render($failedUrl, [
                'form' => $form,
                'paymentIntent' => $paymentIntent,
            ])
        );
    }
}
