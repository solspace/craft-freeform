<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use CraftCms\Cms\Cms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Events\Controllers\ConfigureCORSEvent;
use Solspace\Freeform\Events\Forms\PrepareAjaxResponsePayloadEvent;
use Solspace\Freeform\Events\Forms\SubmitResponseEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\CsrfHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SubmissionsService;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 front-end submit endpoint.
 *
 * `POST|OPTIONS freeform/api/native/submit` — a thin Laravel wrapper around the same
 * services the legacy Yii {@see \Solspace\Freeform\controllers\SubmitController::actionIndex()}
 * uses (`FormsService::getFormById()`, `Form::handleRequest()`, `SubmissionsService::handleSubmission()`).
 * No submit/validation logic is reimplemented here.
 *
 * Request/Response for handleRequest + SubmitResponseEvent.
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
        $origin = $request->headers->get('Origin');
        $cors = $this->dispatcher
            ->dispatch(new ConfigureCORSEvent(self::defaultCorsConfig($this->allowedOrigins())))
            ->getHeaders()
        ;

        if ($request->isMethod('OPTIONS')) {
            return self::applyCors($this->noContent(), $cors, $origin, true);
        }

        try {
            $response = $this->handleSubmit($request);
        } catch (NotFoundHttpException $exception) {
            $response = $this->json(['success' => false, 'message' => $exception->getMessage()], 404);
        }

        return self::applyCors($response, $cors, $origin, false);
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

    /**
     * @return string[]
     */
    protected function allowedOrigins(): array
    {
        return self::normalizeOrigins(Cms::config()->allowedGraphqlOrigins);
    }

    private function toAjaxResponse(Form $form): JsonResponse
    {
        $submission = $form->getSubmission();
        $returnUrl = $this->forms->getReturnUrl($form);

        $fieldErrors = self::collectFieldErrors($form->getLayout()->getFields());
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
            'formErrors' => $form->getErrors(),
            'returnUrl' => $returnUrl,
            'submissionId' => $submission->id ?? null,
            'submissionToken' => $submission->token ?? null,
            'html' => (string) $form->render(),
            'actions' => $form->getActions(),
            'multipage' => $form->isMultiPage(),
            'duplicate' => $form->isDuplicate(),
        ];

        $event = $this->dispatcher->dispatch(new PrepareAjaxResponsePayloadEvent($form, $payload));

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
