<?php

namespace Solspace\Freeform\Tests\Library\Helpers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Helpers\AbTestReport;

#[CoversClass(AbTestReport::class)]
class AbTestReportTest extends TestCase
{
    public function testCumulativeFunnel(): void
    {
        $this->assertSame(
            ['served' => 10, 'interacted' => 6, 'failed' => 1, 'completed' => 3],
            AbTestReport::cumulative(['served' => 4, 'interacted' => 2, 'failed' => 1, 'completed' => 3]),
        );
    }

    public function testStatisticsByVariantOnlyContainsVariantsWithEvents(): void
    {
        $stats = AbTestReport::statisticsByVariant([
            ['abVariantId' => '5', 'status' => 'served', 'count' => '4'],
            ['abVariantId' => '5', 'status' => 'completed', 'count' => '1'],
            ['abVariantId' => '9', 'status' => 'failed', 'count' => 2],
            ['abVariantId' => '9', 'status' => 'bogus', 'count' => 99],
        ]);

        $this->assertSame([5, 9], array_keys($stats));
        $this->assertSame(['served' => 5, 'interacted' => 1, 'failed' => 0, 'completed' => 1], $stats[5]);
        $this->assertSame(['served' => 2, 'interacted' => 2, 'failed' => 2, 'completed' => 0], $stats[9]);
    }

    public function testTotalsByVariantZeroesVariantsWithoutEvents(): void
    {
        $totals = AbTestReport::totalsByVariant([1, 2], [
            ['abVariantId' => 1, 'status' => 'interacted', 'count' => 3],
            ['abVariantId' => 77, 'status' => 'served', 'count' => 9],
        ]);

        $this->assertSame(['served' => 3, 'interacted' => 3, 'failed' => 0, 'completed' => 0], $totals[1]);
        $this->assertSame(AbTestReport::emptyCounts(), $totals[2]);
        $this->assertArrayNotHasKey(77, $totals);
    }

    public function testConversionRate(): void
    {
        $this->assertSame(0.0, AbTestReport::conversionRate(3, 0));
        $this->assertSame(25.0, AbTestReport::conversionRate(1, 4));
    }

    public function testEmptySeriesCoversTheLastDaysOldestFirst(): void
    {
        $now = strtotime('2026-11-30 12:00:00');
        $series = AbTestReport::emptySeries(3, $now);

        $this->assertSame(['2026-11-28', '2026-11-29', '2026-11-30'], array_column($series, 'date'));
        $this->assertSame(
            ['date' => '2026-11-30', 'impressions' => 0, 'interactions' => 0, 'failures' => 0, 'conversions' => 0, 'conversionRate' => 0.0],
            $series[2],
        );
    }

    public function testSeriesByVariantFillsKnownDaysOnly(): void
    {
        $now = strtotime('2026-11-30 12:00:00');
        $series = AbTestReport::seriesByVariant([7], [
            ['abVariantId' => 7, 'status' => 'served', 'day' => '2026-11-29', 'count' => 2],
            ['abVariantId' => 7, 'status' => 'completed', 'day' => '2026-11-29', 'count' => 1],
        ], 2, $now);

        $point = $series[7][0];
        $this->assertEqualsWithDelta(100 / 3, $point['conversionRate'], 0.0001);
        unset($point['conversionRate']);
        $this->assertSame(
            ['date' => '2026-11-29', 'impressions' => 3, 'interactions' => 1, 'failures' => 0, 'conversions' => 1],
            $point,
        );
        $this->assertSame(0, $series[7][1]['impressions']);
    }

    public function testDates(): void
    {
        $this->assertNull(AbTestReport::normalizeDate(null));
        $this->assertNull(AbTestReport::normalizeDate(''));
        $this->assertNull(AbTestReport::normalizeDate('not a date'));
        $this->assertNull(AbTestReport::normalizeDate(['2026-01-01']));
        $this->assertSame('2026-02-03 00:00:00', AbTestReport::normalizeDate('2026-02-03'));

        $this->assertNull(AbTestReport::formatDate(null));
        $this->assertNull(AbTestReport::formatDate('nope'));
        $this->assertSame(date(\DATE_ATOM, strtotime('2026-02-03 04:05:06')), AbTestReport::formatDate('2026-02-03 04:05:06'));
    }

    public function testIsActive(): void
    {
        $now = strtotime('2026-06-15 00:00:00');

        $this->assertFalse(AbTestReport::isActive('2026-06-01 00:00:00', null, false, $now), 'no variants');
        $this->assertFalse(AbTestReport::isActive(null, null, true, $now), 'no start');
        $this->assertFalse(AbTestReport::isActive('2026-07-01 00:00:00', null, true, $now), 'not started');
        $this->assertTrue(AbTestReport::isActive('2026-06-01 00:00:00', null, true, $now), 'open ended');
        $this->assertTrue(AbTestReport::isActive('2026-06-01 00:00:00', '2026-07-01 00:00:00', true, $now));
        $this->assertFalse(AbTestReport::isActive('2026-06-01 00:00:00', '2026-06-10 00:00:00', true, $now), 'ended');
    }

    public function testCalculateDays(): void
    {
        $now = strtotime('2026-06-15 00:00:00');

        $this->assertSame(0, AbTestReport::calculateDays(null, null, $now));
        $this->assertSame(14, AbTestReport::calculateDays('2026-06-01 00:00:00', null, $now));
        $this->assertSame(4, AbTestReport::calculateDays('2026-06-01 00:00:00', '2026-06-05 00:00:00', $now));
        $this->assertSame(14, AbTestReport::calculateDays('2026-06-01 00:00:00', '2026-07-01 00:00:00', $now));
        $this->assertSame(0, AbTestReport::calculateDays('2026-07-01 00:00:00', null, $now));
    }
}
