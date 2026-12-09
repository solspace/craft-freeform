<?php

namespace Solspace\Freeform\Library\Activity;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only grouping. Persisted events and their retention rules stay unchanged. */
class ActivityFeed
{
    public const PAGE_SIZE = 50;

    public static function chainKey(array $row, bool $grouped = true): string
    {
        return $grouped && !empty($row['submissionId'])
            ? 'submission:'.($row['formId'] ?? 0).':'.$row['submissionId']
            : 'event:'.$row['id'];
    }

    public static function page(Builder $query, string $cutoff, int $before = 0, bool $grouped = true, int $after = 0): array
    {
        if (!$grouped) {
            $query = clone $query;
            $total = (int) (clone $query)->count();
            if ($before) {
                $query->where('id', '<', $before);
            }
            if ($after) {
                $query->where('id', '>', $after);
            }
            $rows = $query->orderBy('id', $after ? 'asc' : 'desc')->limit(self::PAGE_SIZE + 1)->get()
                ->map(static fn ($row) => (array) $row)->all()
            ;
            $hasMore = \count($rows) > self::PAGE_SIZE;
            $rows = \array_slice($rows, 0, self::PAGE_SIZE);
            if ($after) {
                $rows = array_reverse($rows);
            }
            foreach ($rows as &$row) {
                $row['chainKey'] = self::chainKey($row, false);
                $row['cursor'] = (int) $row['id'];
            }
            unset($row);

            return ['rows' => $rows, 'hasMore' => $hasMore, 'total' => $total, 'previousCursor' => $rows ? (int) $rows[0]['cursor'] : 0, 'nextCursor' => $rows ? (int) $rows[array_key_last($rows)]['cursor'] : 0];
        }

        // Aggregate only keys, never payloads. Apply the cursor after grouping so a
        // submission cannot reappear on older pages under a different event ID.
        $submissions = (clone $query)->selectRaw('MAX(id) as id')->addSelect(['formId', 'submissionId'])
            ->whereNotNull('submissionId')->groupBy(['formId', 'submissionId'])
        ;
        $standalone = (clone $query)->select(['id', 'formId', 'submissionId'])->whereNull('submissionId');
        $keyQuery = DB::query()->fromSub($submissions->unionAll($standalone), 'activityKeys')
            ->select(['id', 'formId', 'submissionId'])
        ;
        $total = (int) (clone $keyQuery)->count();
        if ($before) {
            $keyQuery->where('id', '<', $before);
        }
        if ($after) {
            $keyQuery->where('id', '>', $after);
        }
        $keys = $keyQuery->orderBy('id', $after ? 'asc' : 'desc')->limit(self::PAGE_SIZE + 1)->get()
            ->map(static fn ($row) => (array) $row)->all()
        ;
        $hasMore = \count($keys) > self::PAGE_SIZE;
        $keys = \array_slice($keys, 0, self::PAGE_SIZE);
        if ($after) {
            $keys = array_reverse($keys);
        }
        if (!$keys) {
            return ['rows' => [], 'hasMore' => false, 'total' => $total, 'previousCursor' => 0, 'nextCursor' => 0];
        }

        $summaries = [];
        $chainKeys = array_values(array_filter($keys, static fn (array $key) => !empty($key['submissionId'])));
        if ($chainKeys) {
            // One bounded batch of groups. The summary includes the complete retained
            // chain, even when a category/outcome filter only matched one of its steps.
            $summaryRows = DB::table('freeform_activity')
                ->selectRaw(
                    "formId, submissionId, COUNT(*) as count,
                    MAX(CASE WHEN level = 'error' THEN id END) as errorId,
                    MAX(CASE WHEN level = 'notice' THEN id END) as noticeId,
                    MAX(CASE WHEN level = 'warning' THEN id END) as warningId,
                    MAX(CASE WHEN level = 'error' AND resolvedAt IS NULL THEN id END) as openErrorId,
                    MAX(CASE WHEN level = 'warning' AND category = 'system' AND resolvedAt IS NULL THEN id END) as openWarningId,
                    MAX(id) as latestId,
                    SUM(CASE WHEN level = 'error' OR (level = 'warning' AND category = 'system') THEN 1 ELSE 0 END) as issueCount,
                    SUM(CASE WHEN (level = 'error' OR (level = 'warning' AND category = 'system')) AND resolvedAt IS NULL THEN 1 ELSE 0 END) as openIssues"
                )
                ->where(static function (Builder $builder) use ($chainKeys): void {
                    foreach ($chainKeys as $key) {
                        $builder->orWhere(static function (Builder $match) use ($key): void {
                            $match->where('formId', $key['formId'])->where('submissionId', $key['submissionId']);
                        });
                    }
                })
                ->where('dateCreated', '>=', $cutoff)
                ->groupBy(['formId', 'submissionId'])
                ->get()
                ->map(static fn ($row) => (array) $row)->all()
            ;
            foreach ($summaryRows as $summary) {
                $summaries[self::chainKey($summary)] = $summary;
            }
        }
        $ids = array_column($keys, 'id');
        foreach ($summaries as $summary) {
            $ids[] = $summary['openErrorId'] ?? $summary['openWarningId'] ?? $summary['errorId'] ?? $summary['warningId'] ?? $summary['noticeId'] ?? $summary['latestId'];
        }
        $records = DB::table('freeform_activity')->whereIn('id', array_unique($ids))->get()
            ->keyBy('id')->map(static fn ($row) => (array) $row)->all()
        ;
        $rows = [];
        foreach ($keys as $key) {
            $chainKey = self::chainKey($key);
            $summary = $summaries[$chainKey] ?? null;
            $head = $summary ? ($summary['openErrorId'] ?? $summary['openWarningId'] ?? $summary['errorId'] ?? $summary['warningId'] ?? $summary['noticeId'] ?? $summary['latestId']) : $key['id'];
            $row = $records[$head] ?? null;
            $latest = $records[$key['id']] ?? null;
            // A concurrent cleanup may have removed a record between these bounded reads.
            if (!$row || !$latest) {
                continue;
            }
            $row['chainKey'] = $chainKey;
            $row['cursor'] = (int) $key['id'];
            $row['latestDate'] = new \DateTimeImmutable($latest['dateCreated'], new \DateTimeZone('UTC'));
            $row['chainCount'] = $summary ? (int) $summary['count'] : 1;
            $row['isChain'] = (bool) $key['submissionId'];
            $row['chainIssueCount'] = $summary ? (int) $summary['issueCount'] : 0;
            $row['chainOpenIssues'] = $summary ? (int) $summary['openIssues'] : 0;
            $row['isResolved'] = $summary ? $row['chainIssueCount'] > 0 && 0 === $row['chainOpenIssues'] : !empty($row['resolvedAt']);
            $rows[] = $row;
        }

        return ['rows' => $rows, 'hasMore' => $hasMore, 'total' => $total, 'previousCursor' => (int) $keys[0]['id'], 'nextCursor' => (int) $keys[array_key_last($keys)]['id']];
    }
}
