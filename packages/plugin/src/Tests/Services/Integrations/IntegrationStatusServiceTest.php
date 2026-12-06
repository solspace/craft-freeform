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
        $service = $this->createPartialMock(IntegrationStatusService::class, ['getNotices', 'getConnectionErrors']);
        $service->method('getNotices')->willReturn([
            ['id' => 1, 'status' => 'retired', 'summary' => 'Provider notice'],
            ['id' => 3, 'status' => 'upgrade'],
            ['id' => 4, 'status' => 'retiring'],
        ]);
        $service->method('getConnectionErrors')->willReturn([
            1 => ['level' => 'error', 'summary' => 'Connection error'],
            2 => ['level' => 'error', 'summary' => 'Invalid credentials'],
        ]);

        $status = $service->getWidgetStatus();

        self::assertSame(2, $status['attention']);
        self::assertSame(2, $status['upcoming']);
        self::assertSame(['error', 'error', 'warning', 'warning'], array_column($status['entries'], 'level'));
        self::assertSame('Provider notice', $status['entries'][0]['summary']);
    }

    public function testWidgetIncludesCachedErrorsWithoutProviderNotices(): void
    {
        $service = $this->createPartialMock(IntegrationStatusService::class, ['getNotices', 'getConnectionErrors']);
        $service->method('getNotices')->willReturn([]);
        $service->method('getConnectionErrors')->willReturn([
            1 => ['level' => 'error', 'name' => 'Campaign Monitor'],
        ]);

        self::assertSame([
            'attention' => 1,
            'upcoming' => 0,
            'entries' => [['level' => 'error', 'name' => 'Campaign Monitor']],
        ], $service->getWidgetStatus());
    }
}
