<?php

namespace Solspace\Freeform\controllers\api\headless;

use craft\web\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Library\Helpers\HashHelper;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

class StripePaymentController extends BaseHeadlessController
{
    public function actionCheckpoint(string $handle): Response
    {
        $this->requirePostRequest();
        $this->getHeadlessAccessService()->requireEnabled();

        $site = $this->request->getQueryParam('site');
        $form = $this->getFormsService()->getFormByHandle($handle, \is_string($site) && '' !== $site ? $site : null);
        if (!$form) {
            throw new NotFoundHttpException(\sprintf('Form "%s" not found.', $handle));
        }
        $this->getHeadlessAccessService()->requireSubmitAccess($form);

        $payload = \Craft::$app->getRequest()->getBodyParams();
        if ([] === $payload && \Craft::$app->getRequest()->getIsJson()) {
            $payload = json_decode(\Craft::$app->getRequest()->getRawBody(), true) ?: [];
        }

        $integrationHash = $payload['integration'] ?? null;
        $paymentIntentId = $payload['paymentIntentId'] ?? null;
        if (!\is_string($integrationHash) || !\is_string($paymentIntentId)) {
            throw new BadRequestHttpException('Missing Stripe payment checkpoint details.');
        }

        $ids = HashHelper::decodeMultiple($integrationHash);
        [$formId, $integrationId, $fieldId] = [
            (int) ($ids[0] ?? 0),
            (int) ($ids[1] ?? 0),
            (int) ($ids[2] ?? 0),
        ];
        if ($formId !== $form->getId()) {
            throw new ForbiddenHttpException('Stripe payment does not belong to this form.');
        }

        $field = $form->getLayout()->getFields()->get($fieldId);
        if (!$field instanceof StripeField || $field->getIntegration()?->getId() !== $integrationId) {
            throw new ForbiddenHttpException('Stripe payment integration is not valid for this form.');
        }

        $validation = $this->getHeadlessSubmitService()->validateForPayment(
            $form,
            \Craft::$app->getRequest(),
        );
        if (!$validation['success']) {
            $response = $this->asJson($validation);
            $response->setStatusCode(422);
            $this->getResponseHelper()->applyNoStore($response);

            return $response;
        }

        // Older headless clients do not include the secret in this request.
        $secret = $payload['paymentIntentClientSecret'] ?? null;
        if (null !== $secret && (!\is_string($secret) || '' === $secret)) {
            throw new BadRequestHttpException('Invalid Stripe payment checkpoint details.');
        }

        $saved = \Craft::$container->get(StripeCheckoutService::class)->save($form, $field, $paymentIntentId, $secret);
        if ($saved) {
            $response = $this->asJson($this->getResponseHelper()->success([
                'paymentIntentId' => $paymentIntentId,
            ]));
        } else {
            $response = $this->asJson([
                'success' => false,
                'paymentUpdateRequired' => true,
                'message' => Freeform::t('The payment details need to be refreshed. Your form values have been kept.'),
            ]);
            $response->setStatusCode(409);
        }
        $this->getResponseHelper()->applyNoStore($response);

        return $response;
    }
}
