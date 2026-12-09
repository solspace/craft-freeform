<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Events\Controllers\ConfigureCORSEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Solspace\Freeform\Http\Controllers\Submit\SubmitController;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared behaviour of the native Craft 6 headless endpoints (anonymous, `craft` + `craft.web` middleware).
 *
 * Serves public headless paths (`freeform/api/forms/<handle>/…`, etc.) when {@see NativeApiRoutes::isEnabled()},
 * and always under `freeform/api/native/…`. Replaces the deleted Yii `controllers\api\headless\BaseHeadlessController`:
 *
 *  **CORS** — origins resolved by {@see HeadlessAccessService::resolveCorsOrigins()} (global / per-form / per-profile
 *    / `allowedGraphqlOrigins`), header set built here in the Yii `Cors` filter shape and passed through
 *    {@see ConfigureCORSEvent} on the {@see FreeformDispatcher}, so one listener serves the Yii and native routes.
 *    Preflight (`OPTIONS`) is answered before any access check, as the Yii filter did.
 *  **Errors** — `yii\web\HttpException`s thrown by the still-Yii services (access, profile, submit) are translated to
 *    Symfony HTTP exceptions and rendered as the headless JSON error envelope (`success: false`) *with* CORS headers,
 *    so browser clients can read the failure.
 *  **Responses** — `{success:false}` payloads default to HTTP 400; mutating endpoints are `Cache-Control: no-store`.
 *
 * Dependencies: the headless services take a `craft\web\Request` (`Craft app->getRequest()`).
 */
abstract class HeadlessController
{
    use TranslatesYiiExceptions;

    /**
     * @deprecated 6.0.0 Listen for {@see ConfigureCORSEvent} via FreeformDispatcher
     */
    public const EVENT_CONFIGURE_CORS = 'configure-headless-cors';

    public function __construct(
        protected readonly HeadlessAccessService $access,
        protected readonly HeadlessResponseHelper $responses,
        protected readonly FormsService $forms,
        protected readonly FreeformDispatcher $dispatcher,
    ) {}

    /**
     * Default CORS configuration — same shape/values as the Yii `BaseHeadlessController::behaviors()`.
     *
     * @param string[] $origins
     *
     * @return array<string, mixed>
     */
    public static function defaultCorsConfig(array $origins): array
    {
        return [
            'Access-Control-Request-Method' => ['GET', 'POST', 'OPTIONS'],
            'Access-Control-Request-Headers' => [
                'Authorization',
                'Cache-Control',
                'Content-Type',
                'X-CSRF-Token',
                'X-Freeform-Context',
                'X-Freeform-Upload-Token',
                'Idempotency-Key',
            ],
            'Access-Control-Allow-Credentials' => !\in_array('*', $origins, true),
            'Access-Control-Max-Age' => 600,
            'Origin' => $origins,
        ];
    }

    /**
     * Payload-driven status: failed payloads are 400 unless a status is given explicitly.
     *
     * @param array<string, mixed> $payload
     */
    public static function statusForPayload(array $payload, ?int $status = null): int
    {
        if (null !== $status) {
            return $status;
        }

        return isset($payload['success']) && false === $payload['success'] ? 400 : 200;
    }

    /**
     * Status of a submit response: 200 on success, 501 for `not_implemented` intents, 422 otherwise.
     *
     * @param array<string, mixed> $payload
     */
    public static function submitStatus(array $payload): int
    {
        if ($payload['success'] ?? false) {
            return 200;
        }

        return 'not_implemented' === ($payload['status'] ?? '') ? 501 : 422;
    }

    /**
     * The failure envelope used when a service throws an HTTP exception.
     *
     * @return array<string, mixed>
     */
    public static function errorEnvelope(string $message): array
    {
        return [
            'success' => false,
            'message' => $message,
            'errors' => [],
        ];
    }

    /**
     * Runs `$handler` inside the CORS + error-translation wrapper.
     *
     * @param \Closure(): Response $handler
     */
    protected function handle(Request $request, ?string $formHandle, ?string $profileName, \Closure $handler): Response
    {
        $origin = $request->headers->get('Origin');
        $cors = $this->dispatcher
            ->dispatch(new ConfigureCORSEvent(
                self::defaultCorsConfig($this->access->resolveCorsOrigins($formHandle, $profileName)),
            ))
            ->getHeaders()
        ;

        if ($request->isMethod('OPTIONS')) {
            return SubmitController::applyCors(new Response('', 204), $cors, $origin, true);
        }

        try {
            $response = $handler();
        } catch (\Throwable $exception) {
            $exception = self::translateYiiException($exception);
            if (!$exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            $response = $this->json(
                self::errorEnvelope($exception->getMessage()),
                $exception->getStatusCode(),
            );
        }

        return SubmitController::applyCors($response, $cors, $origin, false);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function json(array $payload, ?int $status = null, bool $noStore = false): JsonResponse
    {
        $response = new JsonResponse($payload, self::statusForPayload($payload, $status));

        if ($noStore) {
            $response->headers->add($this->responses->noStoreHeaders());
        }

        return $response;
    }

    protected function requireForm(string $handle): Form
    {
        $form = $this->forms->getFormByHandle($handle);
        if (!$form) {
            throw new NotFoundHttpException(\sprintf('Form "%s" not found.', $handle));
        }

        return $form;
    }
}
