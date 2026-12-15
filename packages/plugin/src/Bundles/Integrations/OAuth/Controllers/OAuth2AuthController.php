<?php

namespace Solspace\Freeform\Bundles\Integrations\OAuth\Controllers;

use GuzzleHttp\Exception\TransferException;
use Solspace\Freeform\Bundles\Integrations\OAuth\Providers\OAuth2StateProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\controllers\BaseController;
use Solspace\Freeform\controllers\PopUpTrait;
use Solspace\Freeform\Events\Integrations\OAuth2\FetchTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\TokenPayloadEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2ConnectorInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2TokenError;
use yii\base\Event;
use yii\web\Response;

class OAuth2AuthController extends BaseController
{
    use PopUpTrait;

    protected array|bool|int $allowAnonymous = ['callback'];

    public function __construct(
        $id,
        $module,
        $config,
        private IntegrationLoggerProvider $loggerProvider,
        private OAuth2StateProvider $stateProvider,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionCallback(): Response
    {
        try {
            return $this->completeAuthorization();
        } catch (\Throwable $exception) {
            $this->getLoggerService()->getLogger('oauth', 'freeform-integrations.log')->error(
                'OAuth2 callback could not complete',
                ['exceptionClass' => $exception::class]
            );

            return $this->renderPopUpError(Freeform::t('Authorization could not be completed. Check the integration settings and the Freeform integration log, then try again.'));
        }
    }

    private function completeAuthorization(): Response
    {
        $integrationsService = $this->getIntegrationsService();

        $state = $this->request->get('state');
        $integrationId = \is_string($state) && '' !== $state
            ? $this->stateProvider->extractIntegrationIdFromState($state)
            : null;
        if (!$integrationId) {
            return $this->renderPopUpError(Freeform::t('This authorization session is invalid or has expired. Return to the integration settings and authorize again.'));
        }

        $model = $integrationsService->getById($integrationId);
        if (!$model) {
            return $this->renderPopUpError(Freeform::t('The integration could not be found. Return to Freeform’s integration settings.'));
        }

        $integration = $model->getIntegrationObject();
        if (!$integration instanceof OAuth2ConnectorInterface) {
            return $this->renderPopUpError(Freeform::t('This integration does not support OAuth authorization.'));
        }

        $provider = $integration->getServiceProvider();
        $providerError = $this->request->get('error');
        if ('access_denied' === $providerError) {
            return $this->renderPopUpError(Freeform::t('Authorization with {provider} was declined. Authorize again to grant access.', ['provider' => $provider]));
        }

        $code = $this->request->get('code');
        if (null !== $providerError || !\is_string($code) || '' === $code) {
            $this->loggerProvider->getLogger($integration)->error('OAuth2 callback did not receive an authorization code', [
                'activityIntegrationId' => $integrationId,
                'service' => $provider,
            ]);

            return $this->renderPopUpError(Freeform::t('{provider} did not return an authorization code. Return to the integration settings and authorize again.', ['provider' => $provider]));
        }

        $client = \Craft::createGuzzleClient();
        $payload = [
            'grant_type' => 'authorization_code',
            'client_id' => $integration->getClientId(),
            'client_secret' => $integration->getClientSecret(),
            'redirect_uri' => $integration->getRedirectUri(),
            'code' => $code,
        ];

        $event = new FetchTokenEvent($integration, $payload);
        Event::trigger(
            OAuth2ConnectorInterface::class,
            OAuth2ConnectorInterface::EVENT_BEFORE_AUTHORIZE,
            $event
        );

        try {
            $response = $client->post(
                $integration->getAccessTokenUrl(),
                ['form_params' => $event->getPayload(), 'http_errors' => false]
            );
        } catch (TransferException $exception) {
            $this->loggerProvider->getLogger($integration)->error('OAuth2 token request could not reach the provider', [
                'activityIntegrationId' => $integrationId,
                'activityReason' => ActivityContext::integrationFailure($exception)['reasonCode'],
                'service' => $provider,
                'exceptionClass' => $exception::class,
            ]);

            return $this->renderPopUpError(Freeform::t('Freeform could not reach {provider} to complete authorization. Check the Activity log and try again.', ['provider' => $provider]));
        }

        $responsePayload = json_decode((string) $response->getBody());
        $status = $response->getStatusCode();
        if ($error = OAuth2TokenError::fromResponse($status, $responsePayload)) {
            $this->loggerProvider->getLogger($integration)->error('OAuth2 token exchange failed', [
                'activityIntegrationId' => $integrationId,
                'activityHttpStatus' => $status,
                'activityReason' => ActivityContext::INTEGRATION_OAUTH_FAILED,
                'service' => $provider,
                'code' => $error->getCode(),
            ]);

            return $this->renderPopUpError($error->getMessage($integration));
        }

        Event::trigger(
            OAuth2ConnectorInterface::class,
            OAuth2ConnectorInterface::EVENT_AFTER_AUTHORIZE,
            new TokenPayloadEvent($integration, $responsePayload)
        );

        $model->connectionEstablished = true;

        if (!$integrationsService->save($model, $integration)) {
            $this->loggerProvider->getLogger($integration)->error('OAuth2 connection could not be saved', [
                'activityIntegrationId' => $integrationId,
                'service' => $provider,
            ]);

            return $this->renderPopUpError(Freeform::t('Freeform could not save the connection to {provider}. Check the integration settings and authorize again.', ['provider' => $provider]));
        }

        return $this->closePopUpWindowResponse();
    }
}
