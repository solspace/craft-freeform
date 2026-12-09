<?php

namespace Solspace\Freeform\Tests\Services\Integrations;

use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\Integrations\IntegrationStatusService;

/**
 * @coversNothing
 */
class IntegrationStatusServiceTest extends TestCase
{
    public function testWidgetCountsAnIntegrationOnlyOncePerStatus(): void
    {
        $service = $this->createPartialMock(IntegrationStatusService::class, ['getNotices', 'getConnectionStatus']);
        $service->method('getNotices')->willReturn([
            ['id' => 1, 'status' => 'retired', 'summary' => 'Provider notice'],
            ['id' => 3, 'status' => 'upgrade'],
            ['id' => 4, 'status' => 'retiring'],
        ]);
        $service->method('getConnectionStatus')->willReturn([
            'errors' => [
                1 => ['level' => 'error', 'summary' => 'Connection error', 'connectionErrorSince' => 1234],
                2 => ['level' => 'error', 'summary' => 'Invalid credentials', 'connectionErrorSince' => 2345],
            ],
            'awaiting' => 1,
            'confirmed' => 0,
        ]);

        $status = $service->getWidgetStatus();

        self::assertSame(2, $status['attention']);
        self::assertSame(2, $status['upcoming']);
        self::assertSame(1, $status['awaiting']);
        self::assertSame(['error', 'error', 'warning', 'warning'], array_column($status['entries'], 'level'));
        self::assertSame('Provider notice', $status['entries'][0]['summary']);
        self::assertSame(1234, $status['entries'][0]['connectionErrorSince']);
    }

    public function testNavigationBadgeUsesOneCountAcrossNoticesAndVisibleErrors(): void
    {
        $service = $this->createPartialMock(IntegrationStatusService::class, ['getNotices', 'getConnectionStatus']);
        $service->expects(self::exactly(2))->method('getNotices')->with(false)->willReturn([
            ['id' => 1, 'status' => 'retiring'],
            ['id' => 2, 'status' => 'upgrade'],
        ]);
        $service->expects(self::once())->method('getConnectionStatus')->willReturn([
            'errors' => [1 => ['level' => 'error'], 3 => ['level' => 'error']],
            'awaiting' => 1,
            'confirmed' => 0,
        ]);

        self::assertSame(3, $service->getBadgeCount(true));
        self::assertSame(2, $service->getBadgeCount(false));
    }

    public function testWidgetIncludesStoredErrorsWithoutProviderNotices(): void
    {
        $service = $this->createPartialMock(IntegrationStatusService::class, ['getNotices', 'getConnectionStatus']);
        $service->method('getNotices')->willReturn([]);
        $service->method('getConnectionStatus')->willReturn([
            'errors' => [1 => ['level' => 'error', 'name' => 'Campaign Monitor', 'connectionErrorSince' => 3456]],
            'awaiting' => 1,
            'confirmed' => 0,
        ]);

        self::assertSame([
            'attention' => 1,
            'upcoming' => 0,
            'awaiting' => 1,
            'confirmed' => 0,
            'entries' => [['level' => 'error', 'name' => 'Campaign Monitor', 'connectionErrorSince' => 3456]],
        ], $service->getWidgetStatus());
    }
}
