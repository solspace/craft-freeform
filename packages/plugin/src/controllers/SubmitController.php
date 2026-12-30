<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\controllers;

use Solspace\Freeform\Bundles\Form\Context\Session\Bag\SessionBag;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\SaveForm\SavedFormCleanup;
use Solspace\Freeform\Events\Controllers\ConfigureCORSEvent;
use Solspace\Freeform\Events\Forms\PrepareAjaxResponsePayloadEvent;
use Solspace\Freeform\Events\Forms\SubmitResponseEvent;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Records\SavedFormRecord;
use yii\base\Event;
use yii\filters\Cors;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class SubmitController extends BaseController
{
    public const EVENT_CONFIGURE_CORS = 'configure-cors';

    protected array|bool|int $allowAnonymous = true;

    public function actionIndex(): ?Response
    {
        $request = \Craft::$app->getRequest();
        $isAjaxRequest = $request->getIsAjax();

        $form = $this->getFormFromRequest();

        $requestHandled = $form->handleRequest($request);
        $submissionsService = $this->getSubmissionsService();
        if ($requestHandled && $form->isFormPosted() && $form->isValid() && !$form->getActions() && $form->isFinished()) {
            $submissionsService->handleSubmission($form);

            $form->reset();
            $form->persistState();

            if ($isAjaxRequest) {
                return $this->toAjaxResponse($form);
            }

            $event = new SubmitResponseEvent($form, $this->response);
            Event::trigger(Form::class, Form::EVENT_ON_SUBMIT_RESPONSE, $event);

            return $event->getResponse();
        }

        $form->persistState();

        if ($isAjaxRequest) {
            return $this->toAjaxResponse($form);
        }

        return null;
    }

    public function actionQuickSave(): Response
    {
        $request = \Craft::$app->getRequest();

        $token = $request->post('token', 'qs-'.CryptoHelper::getUniqueToken(30));
        $secret = $request->post('storage-secret');
        if (!\is_string($secret) || '' === $secret) {
            throw new NotFoundHttpException('No secret provided');
        }
        if (!\is_string($token)) {
            throw new NotFoundHttpException('Invalid storage token');
        }

        $form = $this->getFormFromRequest();
        $form->handleRequest($request);

        if ($form->isMarkedAsSpam()) {
            throw new HttpException(417, 'Form is invalid');
        }

        $stripeFields = $form->getLayout()->getFields(StripeField::class);
        if (str_starts_with($token, 'pi_') && \count($stripeFields)) {
            if ($form->hasErrors() || $form->getFieldErrors() || $form->getActions()) {
                return $this->toAjaxResponse($form);
            }

            $record = null;
            foreach ($stripeFields as $field) {
                if ($request->getBodyParam($field->getHandle()) !== $token) {
                    continue;
                }

                try {
                    $record = \Craft::$container->get(StripeCheckoutService::class)->save($form, $field, $token, $secret);
                } catch (HttpException $exception) {
                    $form->addError($exception->getMessage());

                    return $this->toAjaxResponse($form);
                }

                if (!$record) {
                    $form->addError(Freeform::t('The payment details need to be refreshed. Your form values have been kept.'));

                    return $this->toAjaxResponse($form, ['paymentUpdateRequired' => true]);
                }

                break;
            }

            if (!$record) {
                $form->addError(Freeform::t('Payment checkout not found.'));

                return $this->toAjaxResponse($form);
            }
        } else {
            $bag = new SessionBag($form->getId(), $form->getProperties()->toArray(), $form->getAttributes()->toArray());

            $serialized = json_encode($bag);
            $payload = base64_encode(\Craft::$app->security->encryptByKey($serialized, $secret));

            $record = SavedFormRecord::findOne(['token' => $token, 'formId' => $form->getId()]);
            if (!$record) {
                $record = new SavedFormRecord();
                $record->formId = $form->getId();
                $record->token = $token;
            }

            $session = \Craft::$app->getSession();
            $session->open();
            $record->sessionId = $session->getId();
            $record->payload = $payload;
            if (!$record->save()) {
                throw new HttpException(500, 'Could not save the form.');
            }
        }

        $limit = (int) Freeform::getInstance()->settings->getSettingsModel()->saveFormSessionLimit;
        if ($record->sessionId && $limit > 0) {
            (new SavedFormCleanup(\Craft::$app->getDb()))->purgeForSession($record->sessionId, $limit);
        }

        Event::on(
            Form::class,
            Form::EVENT_PREPARE_AJAX_RESPONSE_PAYLOAD,
            static function (PrepareAjaxResponsePayloadEvent $event) use ($record) {
                $event->add('storageToken', $record->token);
            }
        );

        return $this->toAjaxResponse($form);
    }

    public function behaviors(): array
    {
        $generalConfig = \Craft::$app->getConfig()->getGeneral();
        $origins = $generalConfig->allowedGraphqlOrigins;
        if ('*' === $origins) {
            $origins = ['*'];
        }

        $corsHeaders = [
            'Access-Control-Request-Method' => ['POST', 'OPTIONS'],
            'Access-Control-Request-Headers' => [
                'Authorization',
                'Cache-Control',
                'Content-Type',
                'X-Craft-Token',
                'X-Requested-With',
                'HTTP_X_REQUESTED_WITH',
            ],
            'Access-Control-Allow-Credentials' => !\is_array($origins) || !\in_array('*', $origins, true),
            'Access-Control-Max-Age' => 86400,
            'Origin' => \is_array($origins) ? $origins : [$origins],
        ];

        $event = new ConfigureCORSEvent($corsHeaders);
        $this->trigger(self::EVENT_CONFIGURE_CORS, $event);

        return [
            'corsFilter' => [
                'class' => Cors::class,
                'cors' => $event->getHeaders(),
            ],
        ];
    }

    private function toAjaxResponse(Form $form, array $extra = []): Response
    {
        $submission = $form->getSubmission();
        $returnUrl = $this->getFormsService()->getReturnUrl($form);

        $fieldErrors = $form->getFieldErrors();
        $repeaterMissingItems = [];
        foreach ($form->getLayout()->getFields(RepeaterField::class) as $field) {
            if ($keys = $field->getMissingItemKeys()) {
                $repeaterMissingItems[$field->getHandle()] = $keys;
            }
        }

        $success = !$form->hasErrors() && empty($fieldErrors) && !$form->getActions();

        $postedValues = [];
        foreach ($submission as $field) {
            $postedValues[$field->getHandle()] = $field->getValue();
        }

        $form->registerContext();

        $payload = [
            'success' => $success,
            'finished' => $form->isFinished(),
            'onSuccess' => $form->getSettings()->getBehavior()->successBehavior,
            'id' => $submission->getId(),
            'hash' => $form->getHash(),
            'values' => $postedValues,
            'errors' => $fieldErrors,
            'repeaterMissingItems' => (object) $repeaterMissingItems,
            'formErrors' => $form->getErrors(),
            'returnUrl' => $returnUrl,
            'submissionId' => $submission->id ?? null,
            'submissionToken' => $submission->token ?? null,
            'html' => (string) $form->render(),
            'actions' => $form->getActions(),
            'multipage' => $form->isMultiPage(),
            'duplicate' => $form->isDuplicate(),
        ];

        $event = new PrepareAjaxResponsePayloadEvent($form, $payload + $extra);
        Event::trigger(Form::class, Form::EVENT_PREPARE_AJAX_RESPONSE_PAYLOAD, $event);

        $payload = $event->getPayload();
        $payload['returnUrl'] = ReturnUrlPolicy::validateDestination($payload['returnUrl'] ?? null);
        if (null === $payload['returnUrl'] && \in_array($payload['onSuccess'], [
            BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL,
            BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY,
        ], true)) {
            $payload['onSuccess'] = BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD;
        }

        return $this->asJson($payload);
    }

    private function getFormFromRequest(): Form
    {
        $this->requirePostRequest();

        $request = \Craft::$app->getRequest();
        $isAjaxRequest = $request->getIsAjax();

        $formId = SessionContext::getPostedFormId();
        $form = null;
        if (null !== $formId) {
            $uniqueId = SessionContext::getPostedFormUniqueId();
            $site = SessionContext::getPostedSiteHandle() ?: SitesHelper::getFrontendSiteHandle();
            $form = $this->getFormsService()->getFormById($formId, $site, $uniqueId);
        }

        if (!$form) {
            $message = null === $formId
                ? \Craft::t('freeform', 'Form not found')
                : \Craft::t('freeform', 'Form with ID {id} not found', ['id' => $formId]);

            if (!$isAjaxRequest) {
                throw new NotFoundHttpException($message);
            }

            $response = $this->asJson(['success' => false, 'message' => $message]);
            $response->setStatusCode(404);
            $response->send();

            exit;
        }

        return $form;
    }
}
