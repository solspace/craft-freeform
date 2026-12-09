<?php

namespace Solspace\Freeform\Bundles\Integrations\OAuth;

use Solspace\Freeform\Bundles\Integrations\OAuth\Providers\OAuth2StateProvider;
use Solspace\Freeform\Events\Integrations\AuthorizeIntegrationEvent;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\AfterAuthorizeTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\InitiateAuthenticationFlowEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Integrations\OAuth\CallbackOrigin;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2ConnectorInterface;

class OAuth2Bundle extends FeatureBundle
{
    private FreeformDispatcher $dispatcher;

    public function __construct(
        private OAuth2StateProvider $stateProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        // Craft 6 controller for: `Http\Controllers\Cp\IntegrationsAuthorizeController` +
        // `Http\Controllers\OAuth\OAuth2AuthCallbackController` (Yii OAuth2AuthController deleted).

        $this->dispatcher = $dispatcher ?? app(FreeformDispatcher::class);
        $this->dispatcher->listen(AuthorizeIntegrationEvent::class, [$this, 'onAuthorize']);
        $this->dispatcher->listen(AfterAuthorizeTokenEvent::class, [$this, 'onAfterAuthorize']);
        $this->dispatcher->listen(GetAuthorizedClientEvent::class, [$this, 'configureClient']);
    }

    public function onAuthorize(AuthorizeIntegrationEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof OAuth2ConnectorInterface) {
            return;
        }

        $token = CryptoHelper::getUniqueToken(6);

        $payload = [
            'response_type' => 'code',
            'client_id' => $integration->getClientId(),
            'redirect_uri' => $integration->getRedirectUri(),
            'state' => $this->stateProvider->encryptState($integration->getId(), $token),
        ];

        $event = $this->dispatcher->dispatch(new InitiateAuthenticationFlowEvent($integration, $payload));

        $origin = request()->getSchemeAndHttpHost();
        $callback = (string) ($event->getPayload()['redirect_uri'] ?? '');
        if (!CallbackOrigin::matches($callback, $origin)) {
            // Do not log query strings, authorization codes, or credentials.
            Freeform::getInstance()->logger->getLogger('oauth', 'integrations')->error(
                'OAuth2 callback URL does not match the control panel origin',
                ['integrationId' => $integration->getId(), 'expectedOrigin' => $origin, 'callbackHost' => parse_url($callback, \PHP_URL_HOST)]
            );

            throw new IntegrationException(Freeform::t('The callback URL must use this site’s origin: {origin}.', ['origin' => $origin]));
        }

        $queryString = http_build_query($event->getPayload());

        header('Location: '.$integration->getAuthorizeUrl().'?'.$queryString);

        exit;
    }

    public function onAfterAuthorize(AfterAuthorizeTokenEvent $event): void
    {
        $integration = $event->getIntegration();
        $payload = $event->getResponsePayload();

        if (!isset($payload->access_token)) {
            throw new IntegrationException(
                Freeform::t(
                    "No 'access_token' present in auth response for {serviceProvider}",
                    ['serviceProvider' => $integration->getServiceProvider()]
                )
            );
        }

        $integration->setAccessToken($payload->access_token);
    }

    public function configureClient(GetAuthorizedClientEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof OAuth2ConnectorInterface) {
            return;
        }

        $event->addConfig(
            [
                'headers' => [
                    'Authorization' => 'Bearer '.$integration->getAccessToken(),
                    'Content-Type' => 'application/json',
                ],
            ]
        );
    }
}
