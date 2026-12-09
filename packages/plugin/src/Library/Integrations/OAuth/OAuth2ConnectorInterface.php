<?php

namespace Solspace\Freeform\Library\Integrations\OAuth;

use Solspace\Freeform\Events\Integrations\OAuth2\AfterAuthorizeTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\FetchTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\InitiateAuthenticationFlowEvent;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

interface OAuth2ConnectorInterface extends IntegrationInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see InitiateAuthenticationFlowEvent} via FreeformDispatcher
     */
    public const EVENT_INITIATE_AUTHENTICATION_FLOW = 'initiate-authentication-flow';

    /**
     * @deprecated 6.0.0 Listen for {@see FetchTokenEvent} via FreeformDispatcher
     */
    public const EVENT_BEFORE_AUTHORIZE = 'before-authorize';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterAuthorizeTokenEvent} via FreeformDispatcher
     */
    public const EVENT_AFTER_AUTHORIZE = 'after-authorize';

    public function getAccessToken(): string;

    public function setAccessToken(string $accessToken): self;

    /**
     * URL pointing to the OAuth2 authorization endpoint.
     */
    public function getAuthorizeUrl(): string;

    public function getClientId(): string;

    public function getClientSecret(): string;

    public function getRedirectUri(): string;

    /**
     * URL pointing to the OAuth2 access token endpoint.
     */
    public function getAccessTokenUrl(): string;
}
