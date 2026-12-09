<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use GuzzleHttp\Exception\BadResponseException;
use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\APIIntegration;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoint — integration connection check.
 * `GET freeform/api/native/integrations/{id}/status`.
 *
 * Mirrors Yii {@see IntegrationsController::actionStatusCheck()}:
 * `PERMISSION_INTEGRATIONS_ACCESS`; 404 for unknown / non-API integrations; payload
 * `{status: unauthorized|pending|authorized|error, errors: null|string[]}`; a failed check dispatches
 * {@see FailedRequestEvent} once and re-checks when a listener asks for a retry (token refresh).
 *
 * Dependencies: the integration objects / OAuth clients (Guzzle + `IntegrationModel`).
 */
final class IntegrationStatusController
{
    use AuthorizesFreeformRequests;
    use RespondsWithSerializedJson;

    public const STATUS_UNAUTHORIZED = 'unauthorized';
    public const STATUS_PENDING = 'pending';
    public const STATUS_AUTHORIZED = 'authorized';
    public const STATUS_ERROR = 'error';

    public function __construct(
        private readonly IntegrationsService $integrations,
        private readonly IntegrationClientProvider $clientProvider,
        private readonly FreeformDispatcher $dispatcher,
    ) {}

    public function __invoke(int $id): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $integration = $this->integrations->getById($id);
        $integrationObject = $integration?->getIntegrationObject();
        if (!$integrationObject instanceof APIIntegration) {
            throw new NotFoundHttpException('Integration not found');
        }

        if (!$integration->connectionEstablished) {
            return $this->jsonPayload(self::payload(self::STATUS_UNAUTHORIZED));
        }

        try {
            $client = $this->clientProvider->getAuthorizedClient($integrationObject);
        } catch (\Exception $exception) {
            return $this->jsonPayload(self::payload(self::STATUS_ERROR, [$exception->getMessage()]));
        }

        if (!$client) {
            return $this->jsonPayload(self::payload(self::STATUS_PENDING));
        }

        try {
            return $this->jsonPayload(self::payload(self::connectionStatus($integrationObject->checkConnection($client))));
        } catch (\Exception $exception) {
            $event = $this->dispatcher->dispatch(new FailedRequestEvent(null, $integrationObject, $exception));

            if ($event->isRetry()) {
                $client = $this->clientProvider->getAuthorizedClient($integrationObject);

                try {
                    return $this->jsonPayload(self::payload(self::connectionStatus($integrationObject->checkConnection($client))));
                } catch (\Exception $retryException) {
                    // Fall through to report the original failure, like the Yii controller.
                }
            }

            $body = $exception instanceof BadResponseException ? (string) $exception->getResponse()->getBody() : null;

            return $this->jsonPayload(self::payload(self::STATUS_ERROR, [self::errorMessage($exception->getMessage(), $body)]));
        }
    }

    /**
     * @param null|list<string> $errors
     *
     * @return array{status: string, errors: null|list<string>}
     */
    public static function payload(string $status, ?array $errors = null): array
    {
        return ['status' => $status, 'errors' => $errors];
    }

    public static function connectionStatus(bool $connected): string
    {
        return $connected ? self::STATUS_AUTHORIZED : self::STATUS_UNAUTHORIZED;
    }

    /**
     * The provider's response body is more useful than Guzzle's generic message, when there is one.
     */
    public static function errorMessage(string $message, ?string $responseBody): string
    {
        return null !== $responseBody && '' !== $responseBody ? $responseBody : $message;
    }
}
