<?php

namespace Solspace\Freeform\Library\Diagnostics;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inspects queue metadata without reserving, deserializing, or retrying jobs.
 *
 * Supports Laravel's database queue and an explicitly supplied legacy Craft queue.
 */
class QueueHealthScan
{
    private const BATCH_SIZE = 25;
    private const WAIT_WARNING_SECONDS = 3600;

    public function __construct(private ?object $queue = null, private ?int $now = null) {}

    public function getTasks(): array
    {
        if (null === $this->queue && 'database' === config('queue.connections.'.config('queue.default').'.driver')) {
            return [['type' => 'database'], ['type' => 'database-failed']];
        }

        return [['type' => 'queue']];
    }

    public function scanTask(array $task, int $cursor = 0, ?int $maxId = null, int $offset = 0): array
    {
        $result = ['cursor' => $cursor, 'maxId' => $maxId, 'offset' => 0, 'scanned' => 0, 'complete' => true, 'results' => []];
        if (\in_array($task['type'] ?? null, ['database', 'database-failed'], true)) {
            return $this->scanDatabaseTask($result, 'database-failed' === $task['type']);
        }

        $meta = $this->queueMeta();
        if (null === $meta) {
            $result['results'][] = $this->issue('This queue driver does not expose Craft queue metadata. Ask your developer to check its worker and failed jobs.', skipped: true);

            return $result;
        }

        [$table, $channel] = $meta;
        $query = DB::table($table)->where('channel', $channel);
        $maxId ??= (int) (clone $query)->max('id');
        $result['maxId'] = $maxId;
        $rows = (clone $query)->select(['id', 'fail', 'timePushed', 'delay', 'timeUpdated', 'ttr'])
            ->where('id', '>', $cursor)
            ->where('id', '<=', $maxId)
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
        $now = $this->now ?? time();
        foreach ($rows as $row) {
            ++$result['scanned'];
            $result['cursor'] = (int) $row['id'];
            $message = null;
            if ($row['fail']) {
                $message = 'This job failed. Review the error in Queue Manager before retrying it.';
            } elseif (null !== $row['timeUpdated']) {
                if ((int) $row['ttr'] > 0 && (int) $row['timeUpdated'] + (int) $row['ttr'] < $now) {
                    $message = 'This job has exceeded its allowed run time and may be stalled. Ask your developer to check the worker.';
                }
            } elseif ((int) $row['timePushed'] + (int) $row['delay'] + self::WAIT_WARNING_SECONDS <= $now) {
                $message = 'This job has been ready to run for at least an hour. Check that a queue worker is running.';
            }
            if ($message) {
                $result['results'][] = $this->issue($message, (int) $row['id']);
            }
        }
        $result['complete'] = \count($rows) < self::BATCH_SIZE || $result['cursor'] >= $maxId;

        return $result;
    }

    private function scanDatabaseTask(array $result, bool $failed): array
    {
        $connection = config('queue.default');
        $settings = $failed ? config('queue.failed', []) : config('queue.connections.'.$connection, []);
        if ($failed && !\in_array($settings['driver'] ?? null, ['database', 'database-uuids'], true)) {
            $result['results'][] = $this->issue('Failed jobs are not recorded in a database table for this queue.', skipped: true);

            return $result;
        }

        $db = DB::connection($settings[$failed ? 'database' : 'connection'] ?? null);
        $table = $settings['table'] ?? null;
        $columns = $failed ? ['id', 'connection'] : ['id', 'available_at', 'reserved_at'];
        if (!$table || !$db->getSchemaBuilder()->hasColumns($table, $columns)) {
            $result['results'][] = $this->issue('The configured queue table or its metadata could not be found.', skipped: true);

            return $result;
        }

        $query = $db->table($table);
        if ($failed) {
            $query->where('connection', $connection);
        }
        $result['maxId'] ??= (int) (clone $query)->max('id');
        $rows = $query->select($columns)
            ->where('id', '>', $result['cursor'])
            ->where('id', '<=', $result['maxId'])
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->get()
        ;
        $now = $this->now ?? time();
        $retryAfter = (int) ($settings['retry_after'] ?? 60);
        foreach ($rows as $row) {
            ++$result['scanned'];
            $result['cursor'] = (int) $row->id;
            $message = match (true) {
                $failed => 'This job failed. Review the error in Queue Manager before retrying it.',
                null !== $row->reserved_at && $row->reserved_at + $retryAfter <= $now => 'This job has exceeded its reservation time and may be stalled. Check that a queue worker is running.',
                null === $row->reserved_at && $row->available_at + self::WAIT_WARNING_SECONDS <= $now => 'This job has been ready to run for at least an hour. Check that a queue worker is running.',
                default => null,
            };
            if ($message) {
                $result['results'][] = $this->issue($message, (int) $row->id);
            }
        }
        $result['complete'] = $rows->count() < self::BATCH_SIZE || $result['cursor'] >= $result['maxId'];

        return $result;
    }

    /**
     * @return null|array{0: string, 1: string}
     */
    private function queueMeta(): ?array
    {
        if (\is_object($this->queue) && property_exists($this->queue, 'tableName')) {
            $table = preg_replace('/^\{\{%?(.+)\}\}$/', '$1', (string) $this->queue->tableName) ?: (string) $this->queue->tableName;

            return [$table, $this->queue->channel ?? 'queue'];
        }

        if (null === $this->queue && null === config('queue.default') && Schema::hasTable('queue')) {
            return ['queue', 'queue'];
        }

        return null;
    }

    private function issue(string $message, ?int $job = null, bool $skipped = false): array
    {
        return ['context' => null === $job ? ['queueAvailable' => false] : ['job' => $job], 'message' => $message, 'skipped' => $skipped, 'informational' => false];
    }
}
