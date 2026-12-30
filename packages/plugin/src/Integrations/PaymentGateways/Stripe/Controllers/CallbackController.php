<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers;

use craft\helpers\UrlHelper;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCallbackService;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Records\SavedFormRecord;
use Stripe\PaymentIntent;
use Twig\Error\Error as TwigError;
use yii\web\ConflictHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class CallbackController extends BaseStripeController
{
    protected array|bool|int $allowAnonymous = true;

    public function __construct(
        $id,
        $module,
        $config,
        private IsolatedTwig $isolatedTwig,
        private StripeCallbackService $callbackService,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionCallback(): Response
    {
        try {
            [$form, $integration, $field, $hash] = $this->getRequestItems();
        } catch (NotFoundHttpException $exception) {
            return $this->asSerializedJson(['errors' => [$exception->getMessage()]], 404);
        }

        $request = $this->request;

        $token = $request->get('stripe_token');
        $paymentIntentId = $request->get('payment_intent');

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

        $finalized = $this->callbackService->handleSavedForm(
            $form,
            $integration,
            $field,
            $paymentIntent,
            $savedForm,
        );

        if (PaymentIntent::STATUS_SUCCEEDED === $paymentIntent->status) {
            if (!$finalized) {
                throw new ConflictHttpException(Freeform::t('Your payment was received and needs review. Please contact the site owner before trying again.'));
            }

            return $this->redirect($this->resolveRedirect($form, $field, $field->getRedirectSuccess(), [
                'submission' => $form->getSubmission(),
                'paymentIntent' => $paymentIntent,
            ]));
        }

        if (\in_array($paymentIntent->status, [PaymentIntent::STATUS_PROCESSING, PaymentIntent::STATUS_REQUIRES_CAPTURE], true)) {
            throw new ConflictHttpException(Freeform::t('Your payment is still pending. Please contact the site owner before trying again.'));
        }

        return $this->redirect($this->resolveRedirect($form, $field, $field->getRedirectFailed(), ['paymentIntent' => $paymentIntent]));
    }

    private function resolveRedirect(Form $form, StripeField $field, string $override, array $variables): string
    {
        if ('' !== trim($override)) {
            $url = trim(PaymentFieldTwig::render($form, $field, $this->isolatedTwig, $override, $variables));
            if ('' !== $url) {
                return $url;
            }
        }

        try {
            $url = $this->getFormsService()->renderReturnUrlTwig($form, $form->getReturnUrl(), PaymentFieldTwig::publicVariables($variables));
        } catch (TwigError) {
            $url = null;
        }

        return $url ?? UrlHelper::siteUrl(siteId: $form->getSiteId());
    }
}
