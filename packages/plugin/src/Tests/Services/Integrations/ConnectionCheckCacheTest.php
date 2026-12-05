<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Services\Integrations\ConnectionCheckCache;
use yii\caching\ArrayCache;
use yii\mutex\Mutex;

/**
 * @coversNothing
 */
class ConnectionCheckCacheTest extends TestCase
{
    public function testOnlyErrorsFromTheCurrentConfigurationAreRemembered(): void
    {
        $cache = new ArrayCache();
        $mutex = $this->createMock(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $checks = new ConnectionCheckCache($cache, 'test-key', $mutex);
        $integration = new IntegrationModel([
            'uid' => 'connection-1',
            'connectionEstablished' => true,
            'metadata' => ['apiKey' => '$OLD_KEY'],
        ]);
        $edited = clone $integration;
        $edited->metadata = ['apiKey' => '$NEW_KEY'];

        self::assertFalse($checks->getError($integration));
        self::assertTrue($checks->record($integration, 'error'));
        $nextRequest = new ConnectionCheckCache($cache, 'test-key', $mutex);
        self::assertFalse($nextRequest->record($integration, 'error', 'Invalid API Key.'));
        self::assertSame('Invalid API Key.', $nextRequest->getError($integration));
        self::assertFalse($nextRequest->getError($edited));

        self::assertFalse($checks->record($integration, 'pending'));
        self::assertFalse($checks->record($integration, 'unauthorized'));
        self::assertSame('Invalid API Key.', $nextRequest->getError($integration));
        self::assertFalse($checks->record($integration, 'authorized'));
        self::assertFalse($nextRequest->getError($integration));
        self::assertTrue($nextRequest->record($integration, 'error'));
    }

    public function testOnlyUnauthenticatedPushesFlagTheConnection(): void
    {
        $cache = new ArrayCache();
        $mutex = $this->createMock(Mutex::class);
        $mutex->expects(self::once())->method('acquire')->with('freeform:connection-check:connection-1', 0)->willReturn(true);
        $checks = new ConnectionCheckCache($cache, 'test-key', $mutex);
        $integration = new IntegrationModel(['uid' => 'connection-1', 'connectionEstablished' => true]);
        $request = new Request('POST', 'https://example.com');

        foreach ([400, 403, 429, 503] as $status) {
            $checks->recordPushFailure($integration, new RequestException('Failure', $request, new Response($status)));
            self::assertFalse($checks->getError($integration));
        }

        $checks->recordPushFailure($integration, new RequestException('Rejected credentials', $request, new Response(401)));
        self::assertSame('Authorization failed.', $checks->getError($integration));
    }
}
