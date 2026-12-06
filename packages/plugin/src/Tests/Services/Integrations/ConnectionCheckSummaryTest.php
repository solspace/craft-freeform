<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\Integrations\ConnectionCheckSummary;

/**
 * @coversNothing
 */
class ConnectionCheckSummaryTest extends TestCase
{
    public function testUsesShortProviderMessagesAndExcludesUnexpectedDetails(): void
    {
        $unauthorized = new RequestException('Failed', new Request('GET', 'https://example.test'), new Response(401));
        self::assertSame('Invalid API Key.', ConnectionCheckSummary::fromFailure($unauthorized, '{"Message":"Invalid API Key","key":"private-test-value"}'));
        self::assertSame('Authorization denied.', ConnectionCheckSummary::fromFailure($unauthorized, '{"message":"Authorization has been denied for this request."}'));
        $summary = ConnectionCheckSummary::fromFailure($unauthorized, 'Unexpected response containing private-test-value');
        self::assertSame('Authorization failed.', $summary);
        self::assertTrue(ConnectionCheckSummary::requiresAuthorization($summary));

        $providerError = new RequestException('Failed', new Request('GET', 'https://example.test'), new Response(503));
        $summary = ConnectionCheckSummary::fromFailure($providerError, 'Provider temporarily unavailable');
        self::assertSame('Provider service error.', $summary);
        self::assertFalse(ConnectionCheckSummary::requiresAuthorization($summary));
        self::assertNull(ConnectionCheckSummary::fromFailure(new \RuntimeException('Failed'), 'Unexpected response containing private-test-value'));
    }
}
