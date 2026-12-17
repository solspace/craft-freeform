<?php

namespace Solspace\Freeform\Http\Controllers\OAuth;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Integrations\OAuth\Controllers\OAuth2AuthController;
use Solspace\Freeform\Bundles\Integrations\OAuth\Providers\OAuth2StateProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Events\Integrations\OAuth2\AfterAuthorizeTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\FetchTokenEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\SoftPopUpResponses;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2ConnectorInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2TokenError;
use Solspace\Freeform\Services\Integrations\IntegrationsService;

/**
 * Native Craft 6 controller for Yii {@see OAuth2AuthController}.
 *
 * Site: `GET freeform/oauth/callback` · CP (legacy): `GET freeform/oauth/authorize`.
 */
final class OAuth2AuthCallbackController
{
    use SoftPopUpResponses;

    public function __construct(
        private readonly IntegrationsService $integrations,
        private readonly IntegrationLoggerProvider $loggerProvider,
        private readonly OAuth2StateProvider $stateProvider,
    ) {}

    public function callback(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        try {
            return $this->completeAuthorization($request);
        } catch (\Throwable $exception) {
            Freeform::getInstance()->logger->getLogger('oauth', 'integrations')->error(
                'OAuth2 callback could not complete',
                ['exceptionClass' => $exception::class]
            );

            return $this->renderPopUpError(Freeform::t('Authorization could not be completed. Check the integration settings and the Freeform integration log, then try again.'));
        }
    }

    private function completeAuthorization(Request $request): Response
    {
        $code = $request->query('code');
        if (!$code || !\is_string($code)) {
            return $this->renderPopUpError('Code not present');
        }

        $state = $request->query('state');
        if (!$state || !\is_string($state)) {
            return $this->renderPopUpError('State not present');
        }

        $integrationId = $this->stateProvider->extractIntegrationIdFromState($state);
        if (!$integrationId) {
            return $this->renderPopUpError('State is invalid or expired');
        }

        $model = $this->integrations->getById($integrationId);
        if (!$model) {
            return $this->renderPopUpError('Integration not found');
        }

        $integration = $model->getIntegrationObject();
        if (!$integration instanceof OAuth2ConnectorInterface) {
            return $this->renderPopUpError('Integration does not implement OAuth2ConnectorInterface');
        }

        $client = GuzzleHelper::client();
        $payload = [
            'grant_type' => 'authorization_code',
            'client_id' => $integration->getClientId(),
            'client_secret' => $integration->getClientSecret(),
            'redirect_uri' => $integration->getRedirectUri(),
            'code' => $code,
        ];

        $dispatcher = app(FreeformDispatcher::class);
        $event = $dispatcher->dispatch(new FetchTokenEvent($integration, $payload));

        $response = $client->post($integration->getAccessTokenUrl(), [
            'form_params' => $event->getPayload(),
            'http_errors' => false,
        ]);
        $responsePayload = json_decode((string) $response->getBody());
        $error = OAuth2TokenError::fromResponse($response->getStatusCode(), $responsePayload);
        if ($error) {
            $this->loggerProvider->getLogger($integration)->error('OAuth2 authorization failed', [
                'statusCode' => $response->getStatusCode(),
                'providerError' => $error->getCode(),
                'activityIntegrationId' => $integration->getId(),
                'activityHttpStatus' => $response->getStatusCode(),
                'activityReason' => ActivityContext::INTEGRATION_OAUTH_FAILED,
            ]);

            return $this->renderPopUpError($error->getMessage($integration));
        }

        $dispatcher->dispatch(new AfterAuthorizeTokenEvent($integration, $responsePayload));

        $model->connectionEstablished = true;

        $this->integrations->save($model, $integration);

        return $this->closePopUpWindowResponse();
    }
}
