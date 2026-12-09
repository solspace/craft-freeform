<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class ActivityCleanupTest extends TestCase
{
    use UsesCraft6Container;

    private ActivityService $service;

    protected function setUp(): void
    {
        DB::statement('CREATE TABLE freeform_activity (id INTEGER PRIMARY KEY, resolvedAt TEXT, dateCreated TEXT, level TEXT)');
        $settings = (new \ReflectionClass(Settings::class))->newInstanceWithoutConstructor();
        $settings->activityRetentionDays = 30;
        $settings->activityMaxRows = 1000;
        $provider = $this->createStub(SettingsService::class);
        $provider->method('getSettingsModel')->willReturn($settings);
        $this->service = $this->getMockBuilder(ActivityService::class)->onlyMethods(['getSettingsService'])->getMock();
        $this->service->method('getSettingsService')->willReturn($provider);
    }

    public function testPartialExpiryBatchStillContinuesOverflowCleanup(): void
    {
        $this->seed(250, gmdate('Y-m-d H:i:s', time() - 86400 * 45));
        $this->seed(2000, gmdate('Y-m-d H:i:s'));
        self::assertSame(750, $this->service->purge(2));
        self::assertTrue($this->service->shouldContinueCleanup());
        self::assertSame(500, $this->service->purge(2));
        self::assertFalse($this->service->shouldContinueCleanup());
        self::assertSame(1000, (int) DB::table('freeform_activity')->count());
    }

    public function testExpiredRecordsAreRemovedEvenWhenTheirIdsAreNewer(): void
    {
        $this->seed(10, gmdate('Y-m-d H:i:s'));
        $this->seed(4, gmdate('Y-m-d H:i:s', time() - 86400 * 45));
        self::assertSame(4, $this->service->purge(1));
        self::assertSame(range(1, 10), array_map('intval', DB::table('freeform_activity')->orderBy('id')->pluck('id')->all()));
    }

    public function testClearKeepsNewerEventsAndIsBounded(): void
    {
        $this->seed(700, gmdate('Y-m-d H:i:s'));
        self::assertSame(500, $this->service->clearBatch(600));
        self::assertSame(100, $this->service->clearBatch(600));
        self::assertSame(0, $this->service->clearBatch(600));
        self::assertSame(100, (int) DB::table('freeform_activity')->count());
        self::assertSame(601, (int) DB::table('freeform_activity')->min('id'));
    }

    private function seed(int $count, string $date): void
    {
        $rows = array_fill(0, $count, ['dateCreated' => $date, 'level' => 'info']);
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('freeform_activity')->insert($chunk);
        }
    }
}
