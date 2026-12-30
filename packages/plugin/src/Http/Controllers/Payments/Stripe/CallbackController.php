<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use CraftCms\Cms\Support\Url;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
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
            [$form, $integration, $field, $hash] = $this->resolvePaymentContext(
                $request,
                'FF-STRIPE-INTEGRATION',
            );
        } catch (NotFoundHttpException $exception) {
            return $this->serializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $token = $request->query('stripe_token') ?? $request->input('stripe_token');
        $paymentIntentId = $request->query('payment_intent') ?? $request->input('payment_intent');

        if (!\is_string($token) || !\is_string($paymentIntentId) || '' === $token || $token !== $paymentIntentId) {
            throw new NotFoundHttpException('Payment Intent not found');
        }

        $paymentIntent = $integration->getStripeClient()
            ->paymentIntents
            ->retrieve(
                $paymentIntentId,
                ['expand' => ['payment_method', 'invoice.subscription']],
            )
        ;

        if (($paymentIntent->metadata->hash ?? null) !== $hash) {
            throw new NotFoundHttpException('Payment Intent not found');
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

        $success = PaymentIntent::STATUS_SUCCEEDED === $paymentIntent->status;
        $url = $success ? $field->getRedirectSuccess() : $field->getRedirectFailed();
        if (!$url) {
            $destination = Freeform::getInstance()->forms->renderReturnUrlTwig($form, ['paymentIntent' => $paymentIntent], $this->isolatedTwig->render(...));

            return redirect()->away($destination ?: Url::siteUrl());
        }

        $variables = ['form' => $form, 'paymentIntent' => $paymentIntent];
        if ($success) {
            $variables['submission'] = $form->getSubmission();
        }

        return redirect()->away($this->isolatedTwig->render($url, $variables));
    }
}
