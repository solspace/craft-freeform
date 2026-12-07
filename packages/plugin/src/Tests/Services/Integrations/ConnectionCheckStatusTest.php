<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\AI\OpenAI\BaseOpenAIIntegration;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Services\Integrations\ConnectionCheckStatus;
use yii\caching\ArrayCache;
use yii\db\Connection;
use yii\mutex\Mutex;

/**
 * @coversNothing
 */
class ConnectionCheckStatusTest extends TestCase
{
    public function testPendingMigrationLeavesConnectionsAwaitingInsteadOfBreakingNavigation(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('SQLite is required for the connection status storage test.');
        }

        $checks = new ConnectionCheckStatus(new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]), 'test-key', $this->createMock(Mutex::class));
        $integration = new IntegrationModel([
            'id' => 12,
            'class' => BaseOpenAIIntegration::class,
            'enabled' => true,
            'connectionEstablished' => true,
        ]);

        self::assertSame(['status' => 'awaiting', 'summary' => null, 'failedSince' => null, 'checkedAt' => null], $checks->getStatuses([$integration])[12]);
        self::assertNull($checks->record($integration, 'error', null, 100));
    }

    public function testCacheClearKeepsFirstFailureUntilAConfirmedSuccess(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('SQLite is required for the connection status storage test.');
        }

        $db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $db->createCommand()->createTable('{{%freeform_integration_checks}}', [
            'integrationId' => 'integer PRIMARY KEY',
            'fingerprint' => 'string NOT NULL',
            'checkedAt' => 'bigint NOT NULL',
            'failed' => 'boolean NOT NULL',
            'failedSince' => 'bigint',
            'summary' => 'string',
            'dateCreated' => 'datetime NOT NULL',
            'dateUpdated' => 'datetime NOT NULL',
        ])->execute();
        $mutex = $this->createMock(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        $checks = new ConnectionCheckStatus($db, 'test-key', $mutex);
        $integration = new IntegrationModel([
            'id' => 12,
            'uid' => 'connection-1',
            'class' => BaseOpenAIIntegration::class,
            'enabled' => true,
            'connectionEstablished' => true,
            'metadata' => ['apiKey' => '$OLD_KEY'],
        ]);

        self::assertSame('awaiting', $checks->getStatuses([$integration])[12]['status']);
        $checks->record($integration, 'error', 'Invalid API Key.', 0);
        self::assertSame('error', $checks->getStatuses([$integration])[12]['status']);
        self::assertNull($checks->getStatuses([$integration])[12]['failedSince']);
        self::assertSame(['event' => 'integration-recovered', 'failedSince' => null], $checks->record($integration, 'authorized', null, 50));

        self::assertSame('integration-error', $checks->record($integration, 'error', 'Authorization failed.', 100)['event']);
        self::assertNotNull($checks->getStatuses([$integration])[12]['failedSince']);
        $db->createCommand()->update('{{%freeform_integration_checks}}', ['failedSince' => 1796587200], ['integrationId' => 12])->execute();
        $cache = new ArrayCache();
        $cache->set('fixture', true);
        $cache->flush();
        $checks = new ConnectionCheckStatus($db, 'test-key', $mutex);

        self::assertNull($checks->record($integration, 'pending', null, 200));
        self::assertNull($checks->record($integration, 'authorized', null, 90));
        self::assertNull($checks->record($integration, 'error', 'Invalid API Key.', 300));
        self::assertSame(['status' => 'error', 'summary' => 'Invalid API Key.', 'checkedAt' => 300, 'failedSince' => 1796587200], $checks->getStatuses([$integration])[12]);

        self::assertSame(['event' => 'integration-recovered', 'failedSince' => 1796587200], $checks->record($integration, 'authorized', null, 400));
        self::assertNull($checks->record($integration, 'authorized', null, 401));
        self::assertSame(['status' => 'authorized', 'summary' => null, 'checkedAt' => 401, 'failedSince' => null], $checks->getStatuses([$integration])[12]);
        self::assertSame('integration-error', $checks->record($integration, 'error', null, 500)['event']);
        self::assertGreaterThan(1796587200, $checks->getStatuses([$integration])[12]['failedSince']);

        $rotated = clone $integration;
        $rotated->metadata['accessToken'] = 'rotated';
        $checks->carryForwardAfterTokenRefresh($integration, $rotated);
        self::assertSame('error', $checks->getStatuses([$rotated])[12]['status']);
        self::assertSame(500, $checks->getStatuses([$rotated])[12]['checkedAt']);
        self::assertSame('awaiting', $checks->getStatuses([$integration])[12]['status']);

        $edited = clone $integration;
        $edited->metadata = ['apiKey' => '$NEW_KEY'];
        self::assertSame('awaiting', $checks->getStatuses([$edited])[12]['status']);
        $originalStart = $checks->getStatuses([$rotated])[12]['failedSince'];
        self::assertSame(['event' => 'integration-recovered', 'failedSince' => $originalStart], $checks->record($edited, 'authorized', null, 600));
        self::assertNull($checks->record($integration, 'error', null, 550));
        self::assertSame('authorized', $checks->getStatuses([$edited])[12]['status']);

        self::assertSame('integration-error', $checks->record($edited, 'error', str_repeat('é', 256), 700)['event']);
        $longError = $checks->getStatuses([$edited])[12];
        self::assertSame('error', $longError['status']);
        self::assertNull($longError['summary']);
        self::assertSame(700, $longError['checkedAt']);
    }

    public function testOnlyUnauthenticatedPushesFlagTheConnection(): void
    {
        $request = new Request('POST', 'https://example.com');
        foreach ([400, 403, 429, 503] as $status) {
            self::assertFalse(ConnectionCheckStatus::isPushAuthorizationFailure(new RequestException('Failure', $request, new Response($status))));
        }
        self::assertTrue(ConnectionCheckStatus::isPushAuthorizationFailure(new RequestException('Failure', $request, new Response(401))));
    }
}
