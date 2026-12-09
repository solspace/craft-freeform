<?php

namespace Solspace\Freeform\Library\Helpers;

/**
 * Pure (framework-free) A/B test reporting helpers shared by the native Craft 6 `ab-tests` API
 * Extracted verbatim from the Yii `AbTestsController` private helpers.
 *
 * Statistics rows are `{abVariantId, status, count}` where status ∈ served|interacted|failed|completed.
 * The funnel is cumulative: a "completed" event also counts as interacted and served, a "failed" one as
 * interacted and served, an "interacted" one as served.
 */
final class AbTestReport
{
    public const DASHBOARD_DAYS = 21;

    public const STATUS_SERVED = 'served';
    public const STATUS_INTERACTED = 'interacted';
    public const STATUS_FAILED = 'failed';
    public const STATUS_COMPLETED = 'completed';

    /**
     * @return array{served: int, interacted: int, failed: int, completed: int}
     */
    public static function emptyCounts(): array
    {
        return [
            self::STATUS_SERVED => 0,
            self::STATUS_INTERACTED => 0,
            self::STATUS_FAILED => 0,
            self::STATUS_COMPLETED => 0,
        ];
    }

    /**
     * Turns raw per-status event counts into the cumulative funnel.
     *
     * @param array{served: int, interacted: int, failed: int, completed: int} $counts
     *
     * @return array{served: int, interacted: int, failed: int, completed: int}
     */
    public static function cumulative(array $counts): array
    {
        return [
            self::STATUS_SERVED => $counts['served'] + $counts['interacted'] + $counts['failed'] + $counts['completed'],
            self::STATUS_INTERACTED => $counts['interacted'] + $counts['failed'] + $counts['completed'],
            self::STATUS_FAILED => $counts['failed'],
            self::STATUS_COMPLETED => $counts['completed'],
        ];
    }

    /**
     * `GET ab-tests/statistics`: cumulative counts per variant id (only variants that have events).
     *
     * @param iterable<array{abVariantId: int|string, status: string, count: int|string}> $rows
     *
     * @return array<int, array{served: int, interacted: int, failed: int, completed: int}>
     */
    public static function statisticsByVariant(iterable $rows): array
    {
        $raw = [];
        foreach ($rows as $row) {
            $variantId = (int) $row['abVariantId'];
            $raw[$variantId] ??= self::emptyCounts();

            if (\array_key_exists($row['status'], $raw[$variantId])) {
                $raw[$variantId][$row['status']] = (int) $row['count'];
            }
        }

        return array_map(self::cumulative(...), $raw);
    }

    /**
     * Dashboard totals: every requested variant id is present (zeroed when it has no events).
     *
     * @param list<int>                                                                   $variantIds
     * @param iterable<array{abVariantId: int|string, status: string, count: int|string}> $rows
     *
     * @return array<int, array{served: int, interacted: int, failed: int, completed: int}>
     */
    public static function totalsByVariant(array $variantIds, iterable $rows): array
    {
        $raw = [];
        foreach ($variantIds as $variantId) {
            $raw[$variantId] = self::emptyCounts();
        }

        foreach ($rows as $row) {
            $variantId = (int) $row['abVariantId'];
            if (isset($raw[$variantId], $raw[$variantId][$row['status']])) {
                $raw[$variantId][$row['status']] = (int) $row['count'];
            }
        }

        return array_map(self::cumulative(...), $raw);
    }

    /**
     * Conversion rate in percent (0 when nothing was served).
     */
    public static function conversionRate(int $completed, int $served): float
    {
        return $served > 0 ? ($completed / $served) * 100 : 0.0;
    }

    /**
     * One zeroed point per day, oldest first, ending on `$now`'s day.
     *
     * @return list<array{date: string, impressions: int, interactions: int, failures: int, conversions: int, conversionRate: float}>
     */
    public static function emptySeries(int $days, int $now): array
    {
        $series = [];
        for ($i = $days - 1; $i >= 0; --$i) {
            $series[] = self::seriesPoint(date('Y-m-d', strtotime("-{$i} days", $now)), self::emptyCounts());
        }

        return $series;
    }

    /**
     * Daily series for each variant, over the last `$days` days.
     *
     * @param list<int>                                                                                $variantIds
     * @param iterable<array{abVariantId: int|string, status: string, day: string, count: int|string}> $rows
     *
     * @return array<int, list<array{date: string, impressions: int, interactions: int, failures: int, conversions: int, conversionRate: float}>>
     */
    public static function seriesByVariant(array $variantIds, iterable $rows, int $days, int $now): array
    {
        $byDay = [];
        foreach ($rows as $row) {
            $variantId = (int) $row['abVariantId'];
            $byDay[$variantId][$row['day']] ??= self::emptyCounts();

            if (\array_key_exists($row['status'], $byDay[$variantId][$row['day']])) {
                $byDay[$variantId][$row['day']][$row['status']] = (int) $row['count'];
            }
        }

        $result = [];
        foreach ($variantIds as $variantId) {
            $result[$variantId] = array_map(
                static fn (array $point): array => self::seriesPoint(
                    $point['date'],
                    $byDay[$variantId][$point['date']] ?? self::emptyCounts(),
                ),
                self::emptySeries($days, $now),
            );
        }

        return $result;
    }

    /**
     * @param array{served: int, interacted: int, failed: int, completed: int} $rawCounts
     *
     * @return array{date: string, impressions: int, interactions: int, failures: int, conversions: int, conversionRate: float}
     */
    public static function seriesPoint(string $date, array $rawCounts): array
    {
        $funnel = self::cumulative($rawCounts);

        return [
            'date' => $date,
            'impressions' => $funnel['served'],
            'interactions' => $funnel['interacted'],
            'failures' => $funnel['failed'],
            'conversions' => $funnel['completed'],
            'conversionRate' => self::conversionRate($funnel['completed'], $funnel['served']),
        ];
    }

    /**
     * Parses a posted date into the `Y-m-d H:i:s` the records store; empty / unparseable → `null`.
     */
    public static function normalizeDate(mixed $value): ?string
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp ? date('Y-m-d H:i:s', $timestamp) : null;
    }

    /**
     * Stored date → ISO 8601 (`DATE_ATOM`); empty / unparseable → `null`.
     */
    public static function formatDate(?string $value): ?string
    {
        if (!$value) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp ? date(\DATE_ATOM, $timestamp) : null;
    }

    /**
     * A test is active once it has variants and a start date in the past, until its end date (if any) passes.
     */
    public static function isActive(?string $startDate, ?string $endDate, bool $hasVariants, int $now): bool
    {
        if (!$hasVariants || !$startDate) {
            return false;
        }

        $start = strtotime($startDate);
        if (!$start || $start > $now) {
            return false;
        }

        if (!$endDate) {
            return true;
        }

        $end = strtotime($endDate);

        return !$end || $end > $now;
    }

    /**
     * Whole days the test has run: from the start date until now (or the end date, when already past).
     */
    public static function calculateDays(?string $startDate, ?string $endDate, int $now): int
    {
        $start = $startDate ? strtotime($startDate) : false;
        if (!$start) {
            return 0;
        }

        $end = $now;
        if ($endDate) {
            $endTimestamp = strtotime($endDate);
            if ($endTimestamp && $endTimestamp < $end) {
                $end = $endTimestamp;
            }
        }

        if ($end < $start) {
            return 0;
        }

        return (int) floor(($end - $start) / 86400);
    }
}
