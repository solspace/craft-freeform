<?php

namespace Solspace\Freeform\Events\Integrations\OAuth2;

use Solspace\Freeform\Library\Integrations\OAuth\OAuth2ConnectorInterface;

/**
 * Base for token-response events (no Yii base). Dispatch a phase subclass:
 * {@see AfterAuthorizeTokenEvent} or {@see AfterRefreshTokenEvent}.
 */
abstract class TokenPayloadEvent
{
    public function __construct(
        private OAuth2ConnectorInterface $integration,
        private \stdClass $responsePayload,
    ) {}

    public function getIntegration(): OAuth2ConnectorInterface
    {
        return $this->integration;
    }

    public function getResponsePayload(): \stdClass
    {
        return $this->responsePayload;
    }
}
