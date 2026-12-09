<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\Integrations\ConnectionCheckRunner;
use Solspace\Freeform\Services\Integrations\ConnectionCheckSummary;

/**
 * @coversNothing
 */
class ConnectionCheckSummaryTest extends TestCase
{
    public function testAutomaticChecksDistinguishAuthorizationAndInconclusiveFailures(): void
    {
        $request = new Request('GET', 'https://example.test');
        foreach ([429, 500, 503] as $status) {
            $failure = new RequestException('Failed', $request, new Response($status));
            self::assertNull(ConnectionCheckRunner::confirmedBackgroundFailure($failure, 'Invalid API Key.'));
        }

        self::assertNull(ConnectionCheckRunner::confirmedBackgroundFailure(null, null));
        self::assertNull(ConnectionCheckRunner::confirmedBackgroundFailure(new \RuntimeException('timeout'), 'Connection timed out.'));
        $unauthorized = new RequestException('Failed', $request, new Response(401));
        self::assertSame('Authorization failed.', ConnectionCheckRunner::confirmedBackgroundFailure($unauthorized, null));

        $invalidGrant = new RequestException('Failed', $request, new Response(400));
        $summary = ConnectionCheckSummary::fromFailure($invalidGrant, '{"error":"invalid_grant"}');
        self::assertSame('Authorization failed.', ConnectionCheckRunner::confirmedBackgroundFailure($invalidGrant, $summary));
    }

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
