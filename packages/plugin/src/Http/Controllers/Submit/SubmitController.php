<?php

namespace Solspace\Freeform\Http\Controllers\Submit;

use CraftCms\Cms\Cms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Form\Context\Session\Bag\SessionBag;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\SaveForm\SavedFormCleanup;
use Solspace\Freeform\Events\Controllers\ConfigureCORSEvent;
use Solspace\Freeform\Events\Forms\PrepareAjaxResponsePayloadEvent;
use Solspace\Freeform\Events\Forms\SubmitResponseEvent;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Services\StripeCheckoutService;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Helpers\CsrfHelper;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\SavedFormRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SubmissionsService;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 front-end submit endpoint.
 *
 * Parallel: `POST|OPTIONS freeform/api/native/submit` (+ `/quick-save`).
 * When {@see NativeApiRoutes::isEnabled()}, also remounted at
 * Yii public paths `freeform/submit`, `freeform/validate`, and `freeform/submit/quick-save`.
 *
 * Thin Laravel wrapper around the same services Yii `controllers/SubmitController` used
 * (`FormsService::getFormById()`, `Form::handleRequest()`, `SubmissionsService::handleSubmission()`).
 *
 * Request/Response for handleRequest + SubmitResponseEvent; SavedFormRecord still AR.
 */
final class SubmitController
{
    public function __construct(
        private readonly FormsService $forms,
        private readonly SubmissionsService $submissions,
        private readonly FreeformDispatcher $dispatcher,
    ) {}

    public function __invoke(Request $request): SymfonyResponse
    {
        return $this->respond($request, fn () => $this->handleSubmit($request));
    }

    /**
     * `POST|OPTIONS …/quick-save` — port of Yii `SubmitController::actionQuickSave()`.
     */
    public function quickSave(Request $request): SymfonyResponse
    {
        return $this->respond($request, fn () => $this->handleQuickSave($request));
    }

    /**
     * Default CORS configuration, same shape/values as legacy Yii `SubmitController::behaviors()`
     * so one {@see ConfigureCORSEvent} listener works for both entry points.
     *
     * @param string[] $origins
     *
     * @return array<string, mixed>
     */
    public static function defaultCorsConfig(array $origins): array
    {
        return [
            'Access-Control-Request-Method' => ['POST', 'OPTIONS'],
            'Access-Control-Request-Headers' => [
                'Authorization',
                'Cache-Control',
                'Content-Type',
                'X-Craft-Token',
                'X-Requested-With',
                'HTTP_X_REQUESTED_WITH',
            ],
            'Access-Control-Allow-Credentials' => !\in_array('*', $origins, true),
            'Access-Control-Max-Age' => 86400,
            'Origin' => $origins,
        ];
    }

    /**
     * Normalises Craft's `allowedGraphqlOrigins` (`'*'`, list, `false`, `null`) to a list of origins.
     *
     * @return string[]
     */
    public static function normalizeOrigins(mixed $origins): array
    {
        if ('*' === $origins) {
            return ['*'];
        }

        if (!\is_array($origins)) {
            return [];
        }

        return array_values(array_filter($origins, static fn ($origin) => \is_string($origin) && '' !== $origin));
    }

    /**
     * Translates a (Yii `Cors`-style) config into response headers and applies them.
     *
     * @param array<string, mixed> $cors
     */
    public static function applyCors(SymfonyResponse $response, array $cors, ?string $requestOrigin, bool $preflight): SymfonyResponse
    {
        foreach (self::toResponseHeaders($cors, $requestOrigin, $preflight) as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $cors
     *
     * @return array<string, string>
     */
    public static function toResponseHeaders(array $cors, ?string $requestOrigin, bool $preflight): array
    {
        $origins = (array) ($cors['Origin'] ?? []);
        $credentials = filter_var($cors['Access-Control-Allow-Credentials'] ?? false, \FILTER_VALIDATE_BOOLEAN);

        $headers = [];
        $headers['Vary'] = 'Origin';

        if (!$requestOrigin || !\in_array('*', $origins, true) && !\in_array($requestOrigin, $origins, true)) {
            return $headers;
        }

        // A wildcard is never valid together with credentials; echo the concrete origin instead.
        $headers['Access-Control-Allow-Origin'] = \in_array('*', $origins, true) && !$credentials ? '*' : $requestOrigin;

        if ($credentials) {
            $headers['Access-Control-Allow-Credentials'] = 'true';
        }

        if ($preflight) {
            if (isset($cors['Access-Control-Request-Method'])) {
                $headers['Access-Control-Allow-Methods'] = implode(', ', (array) $cors['Access-Control-Request-Method']);
            }

            if (isset($cors['Access-Control-Request-Headers'])) {
                $headers['Access-Control-Allow-Headers'] = implode(', ', (array) $cors['Access-Control-Request-Headers']);
            }

            if (isset($cors['Access-Control-Max-Age'])) {
                $headers['Access-Control-Max-Age'] = (string) $cors['Access-Control-Max-Age'];
            }
        }

        return $headers;
    }

    /**
     * Only same-host referers are used for the non-AJAX "back to the form" redirect.
     */
    public static function safeReferer(?string $referer, string $host): string
    {
        if (!$referer) {
            return '/';
        }

        $parts = parse_url($referer);
        if (false === $parts) {
            return '/';
        }

        if (isset($parts['host']) && 0 !== strcasecmp($parts['host'], $host)) {
            return '/';
        }

        return $referer;
    }

    /**
     * @param iterable<mixed> $fields objects exposing `hasErrors()`, `getHandle()` and `getErrors()`
     *
     * @return array<string, array<string>>
     */
    public static function collectFieldErrors(iterable $fields): array
    {
        $errors = [];
        foreach ($fields as $field) {
            if ($field->hasErrors()) {
                $errors[$field->getHandle()] = $field->getErrors();
            }
        }

        return $errors;
    }

    /**
     * Legacy parity: a missing/empty secret is rejected; non-string values are not usable keys.
     */
    public static function resolveStorageSecret(mixed $secret): ?string
    {
        return \is_string($secret) && '' !== $secret ? $secret : null;
    }

    /**
     * Reuses the client token or mints a `qs-` prefixed one.
     *
     * @param \Closure(): string $generate
     */
    public static function resolveQuickSaveToken(mixed $token, \Closure $generate): string
    {
        if (\is_string($token) && '' !== $token) {
            return $token;
        }

        return 'qs-'.$generate();
    }

    protected function handleSubmit(Request $request): SymfonyResponse
    {
        $csrfEnabled = Cms::config()->enableCsrfProtection;
        if ((true === $csrfEnabled || (null === $csrfEnabled && null !== csrf_token()))
            && !CsrfHelper::validateToken(
                $request->header('X-CSRF-Token') ?? $request->input('_token')
            )
        ) {
            return $this->json(['success' => false, 'message' => 'Unable to verify your data submission.'], 400);
        }

        $isAjax = $request->ajax();
        $form = $this->getFormFromRequest();

        $requestHandled = $form->handleRequest($request);
        if ($requestHandled && $form->isFormPosted() && $form->isValid() && !$form->getActions() && $form->isFinished()) {
            $this->submissions->handleSubmission($form);

            $form->reset();
            $form->persistState();

            if ($isAjax) {
                return $this->toAjaxResponse($form);
            }

            $event = $this->dispatcher->dispatch(new SubmitResponseEvent($form, new Response()));

            return $event->getResponse();
        }

        $form->persistState();

        if ($isAjax) {
            return $this->toAjaxResponse($form);
        }

        // Legacy returns null here and Craft re-renders the posted template with the persisted
        // session state. A native route has no template to fall back to, so go back to the form.
        return new RedirectResponse(
            self::safeReferer($request->headers->get('Referer'), $request->getHost()),
            303,
        );
    }

    protected function handleQuickSave(Request $request): SymfonyResponse
    {
        $secret = self::resolveStorageSecret($request->post('storage-secret'));
        if (null === $secret) {
            throw new NotFoundHttpException('No secret provided');
        }

        $token = self::resolveQuickSaveToken(
            $request->post('token'),
            static fn () => CryptoHelper::getUniqueToken(30),
        );

        $form = $this->getFormFromRequest();
        $form->handleRequest($request);

        if ($form->isMarkedAsSpam()) {
            throw new HttpException(417, 'Form is invalid');
        }

        if (str_starts_with($token, 'pi_')) {
            return $this->saveStripeCheckout($request, $form, $token, $secret);
        }

        $bag = new SessionBag($form->getId(), $form->getProperties()->toArray(), $form->getAttributes()->toArray());
        $payload = base64_encode(SecurityHelper::encryptByKey(json_encode($bag), $secret));

        $record = SavedFormRecord::findOne(['token' => $token, 'formId' => $form->getId()]);
        if (!$record) {
            $record = new SavedFormRecord();
            $record->formId = $form->getId();
            $record->token = $token;
            $record->countsTowardSessionLimit = true;
        }

        session()->start();
        $record->sessionId = session()->getId();
        $record->payload = $payload;
        if (!$record->save()) {
            throw new HttpException(500, 'Could not save the form.');
        }

        $limit = Freeform::getInstance()->getSettings()->saveFormSessionLimit;
        if ($record->sessionId && $limit > 0) {
            app(SavedFormCleanup::class)->purgeForSession($record->sessionId, $limit);
        }

        $this->dispatcher->once(
            PrepareAjaxResponsePayloadEvent::class,
            static function (PrepareAjaxResponsePayloadEvent $event) use ($record) {
                $event->add('storageToken', $record->token);
            }
        );

        return $this->toAjaxResponse($form);
    }

    /**
     * @return string[]
     */
    protected function allowedOrigins(): array
    {
        return self::normalizeOrigins(Cms::config()->allowedGraphqlOrigins);
    }

    private function saveStripeCheckout(Request $request, Form $form, string $token, string $secret): JsonResponse
    {
        if ($form->hasErrors() || self::collectFieldErrors($form->getLayout()->getFields()) || $form->getActions()) {
            return $this->toAjaxResponse($form);
        }

        foreach ($form->getLayout()->getFields(StripeField::class) as $field) {
            if ($request->input($field->getHandle()) !== $token) {
                continue;
            }

            try {
                $record = app(StripeCheckoutService::class)->save($form, $field, $token, $secret);
            } catch (HttpException $exception) {
                $form->addError(Freeform::t($exception->getMessage()));

                return $this->toAjaxResponse($form);
            }
            if (!$record) {
                $form->addError(Freeform::t('The payment details need to be refreshed. Your form values have been kept.'));

                return $this->toAjaxResponse($form, ['paymentUpdateRequired' => true]);
            }

            return $this->toAjaxResponse($form, ['storageToken' => $record->token]);
        }

        $form->addError(Freeform::t('Payment checkout not found.'));

        return $this->toAjaxResponse($form);
    }

    /**
     * Shared CORS + AJAX-404 wrapper for the POST endpoints.
     *
     * @param \Closure(): SymfonyResponse $handler
     */
    private function respond(Request $request, \Closure $handler): SymfonyResponse
    {
        $origin = $request->headers->get('Origin');
        $cors = $this->dispatcher
            ->dispatch(new ConfigureCORSEvent(self::defaultCorsConfig($this->allowedOrigins())))
            ->getHeaders()
        ;

        if ($request->isMethod('OPTIONS')) {
            return self::applyCors($this->noContent(), $cors, $origin, true);
        }

        try {
            $response = $handler();
        } catch (NotFoundHttpException $exception) {
            $response = $this->json(['success' => false, 'message' => $exception->getMessage()], 404);
        } catch (HttpException $exception) {
            $response = $this->json(['success' => false, 'message' => $exception->getMessage()], $exception->getStatusCode());
        }

        return self::applyCors($response, $cors, $origin, false);
    }

    private function toAjaxResponse(Form $form, array $extra = []): JsonResponse
    {
        $submission = $form->getSubmission();
        $returnUrl = $this->forms->getReturnUrl($form);

        $fieldErrors = self::collectFieldErrors($form->getLayout()->getFields());
        $repeaterMissingItems = [];
        foreach ($form->getLayout()->getFields(RepeaterField::class) as $repeater) {
            $fieldErrors += $repeater->getItemErrors();
            if ($keys = $repeater->getMissingItemKeys()) {
                $repeaterMissingItems[$repeater->getHandle()] = $keys;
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

        $event = $this->dispatcher->dispatch(new PrepareAjaxResponsePayloadEvent($form, $payload + $extra));

        return $this->json($event->getPayload());
    }

    private function getFormFromRequest(): Form
    {
        $formId = SessionContext::getPostedFormId();
        $uniqueId = SessionContext::getPostedFormUniqueId();
        $site = SessionContext::getPostedSiteHandle() ?: SitesHelper::getFrontendSiteHandle();

        $form = $formId ? $this->forms->getFormById($formId, $site, $uniqueId) : null;
        if (!$form) {
            throw new NotFoundHttpException(\sprintf('Form with ID %s not found', $formId ?? 'null'));
        }

        return $form;
    }

    private function json(mixed $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse($data, $status);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function noContent(): Response
    {
        $response = new Response('', 204);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
