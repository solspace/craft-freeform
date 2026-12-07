<?php

namespace Solspace\Freeform\Services\Integrations;

use GuzzleHttp\Exception\RequestException;
use Solspace\Freeform\Library\Activity\ActivityContext;

class ConnectionCheckSummary
{
    public static function requiresAuthorization(?string $summary): bool
    {
        return \in_array($summary, [
            'Invalid API Key.',
            'Access token expired.',
            'Invalid access token.',
            'Authorization denied.',
            'Authorization failed.',
        ], true);
    }

    public static function fromFailure(\Throwable $failure, string $message): ?string
    {
        // Store a short, predefined message without retaining the provider payload.
        $message = substr($message, 0, 4096);
        $status = $failure instanceof RequestException ? $failure->getResponse()?->getStatusCode() : null;
        $reason = ActivityContext::integrationFailure($failure)['reasonCode'] ?? null;

        return match (true) {
            1 === preg_match('/\binvalid api key\b|\bapi key (?:is )?invalid\b/i', $message) => 'Invalid API Key.',
            1 === preg_match('/\b(?:access )?token (?:has )?expired\b|\bexpired (?:access )?token\b/i', $message) => 'Access token expired.',
            1 === preg_match('/\binvalid (?:access )?token\b|\b(?:access )?token (?:is )?invalid\b/i', $message) => 'Invalid access token.',
            1 === preg_match('/\bauthorization (?:has been )?denied\b/i', $message) => 'Authorization denied.',
            400 === $status && 1 === preg_match('/"error"\s*:\s*"invalid_grant"/i', $message) => 'Authorization failed.',
            401 === $status => 'Authorization failed.',
            403 === $status => 'Access denied.',
            429 === $status => 'Provider rate limit reached.',
            null !== $status && $status >= 500 => 'Provider service error.',
            null !== $status && $status >= 400 => 'Provider rejected the request.',
            ActivityContext::INTEGRATION_TIMEOUT === $reason => 'Connection timed out.',
            ActivityContext::INTEGRATION_DNS === $reason => 'Provider hostname could not be resolved.',
            ActivityContext::INTEGRATION_TLS === $reason => 'Secure connection failed.',
            ActivityContext::INTEGRATION_CONNECTION === $reason => 'Could not reach the provider.',
            default => null,
        };
    }
}
