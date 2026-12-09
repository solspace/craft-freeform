<?php

namespace Solspace\Freeform\Library\Integrations\OAuth;

use Solspace\Freeform\Events\Integrations\OAuth2\AfterRefreshTokenEvent;

interface OAuth2RefreshTokenInterface extends OAuth2ConnectorInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see AfterRefreshTokenEvent} via FreeformDispatcher
     */
    public const EVENT_AFTER_REFRESH = 'after-refresh';

    public function getRefreshToken(): string;

    public function setRefreshToken(string $refreshToken): self;

    public function getIssuedAt(): int;

    public function setIssuedAt(int $issuedAt): self;

    public function getExpiresIn(): int;

    public function setExpiresIn(int $expiresIn): self;
}
