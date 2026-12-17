<?php

namespace Solspace\Freeform\Library\Integrations\OAuth;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\EmailMarketing\Mailchimp\MailchimpIntegrationInterface;

final class OAuth2TokenError
{
    private function __construct(
        private int $status,
        private ?string $code,
    ) {}

    public static function fromResponse(int $status, mixed $payload): ?self
    {
        $error = $payload->error ?? null;
        $token = $payload->access_token ?? null;
        if ($status >= 200 && $status < 300 && null === $error && \is_string($token) && '' !== $token) {
            return null;
        }

        // Only recognized OAuth codes may reach diagnostics. Provider descriptions can contain secrets.
        $code = match ($error) {
            'invalid_request', 'invalid_client', 'invalid_grant', 'unauthorized_client',
            'unsupported_grant_type', 'invalid_scope', 'access_denied' => $error,
            default => null,
        };

        return new self($status, $code);
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function getMessage(OAuth2ConnectorInterface $integration): string
    {
        $mailchimp = $integration instanceof MailchimpIntegrationInterface;
        $params = ['provider' => $integration->getServiceProvider()];

        return match (true) {
            429 === $this->status => Freeform::t('{provider} received too many authorization requests. Wait a moment and authorize again.', $params),
            $this->status >= 500 => Freeform::t('{provider} returned a server error. Try authorizing again in a few minutes.', $params),
            'invalid_grant' === $this->code && $mailchimp => Freeform::t('Mailchimp rejected the authorization code. Confirm the Redirect URI in Mailchimp’s Registered Apps exactly matches Freeform’s OAuth 2.0 Return URI, then start authorization again.'),
            'invalid_grant' === $this->code => Freeform::t('{provider} rejected the authorization code. Check the registered redirect URI and start authorization again.', $params),
            ('invalid_client' === $this->code || 401 === $this->status) && $mailchimp => Freeform::t('Mailchimp rejected the app credentials. In Mailchimp’s Registered Apps, confirm the saved Client ID and Client Secret are current and belong to the same app, then authorize again.'),
            'invalid_client' === $this->code || 401 === $this->status => Freeform::t('{provider} rejected the app credentials. Verify the Client ID and Client Secret, save your settings, then authorize again.', $params),
            'access_denied' === $this->code || 'unauthorized_client' === $this->code || 403 === $this->status => Freeform::t('{provider} denied authorization. Check the app and account permissions, then authorize again.', $params),
            $mailchimp && $this->status >= 400 => Freeform::t('Mailchimp rejected the authorization request. Check the Client ID and Client Secret in Mailchimp’s Registered Apps and make sure the Redirect URI exactly matches Freeform’s OAuth 2.0 Return URI. Save your settings and authorize again.'),
            $this->status >= 400 => Freeform::t('{provider} rejected the authorization request. Check the integration settings and the Activity log, then authorize again.', $params),
            default => Freeform::t('{provider} did not return a usable access token. Check the Activity log and try authorizing again.', $params),
        };
    }
}
