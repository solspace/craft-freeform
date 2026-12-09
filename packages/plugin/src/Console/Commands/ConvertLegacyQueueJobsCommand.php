<?php

namespace Solspace\Freeform\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Jobs\LegacyQueuePayload;

final class ConvertLegacyQueueJobsCommand extends Command
{
    protected $signature = 'freeform:queue:convert-legacy
        {--apply : Update the stored payloads after stopping queue workers}';

    protected $description = 'Convert legacy Freeform jobs and failed jobs in Laravel database queues';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $queues = [];
        foreach (config('queue.connections', []) as $connection) {
            if ('database' === ($connection['driver'] ?? null)) {
                $db = DB::connection($connection['connection'] ?? null);
                $table = $connection['table'];
                $queues[$db->getName().':'.$table] = [$db, $table, false];
            }
        }

        $failed = config('queue.failed', []);
        if (\in_array($failed['driver'] ?? null, ['database', 'database-uuids'], true)) {
            $db = DB::connection($failed['database'] ?? null);
            $queues[$db->getName().':'.$failed['table']] = [$db, $failed['table'], true];
        }

        $count = 0;
        foreach ($queues as [$db, $table, $isFailed]) {
            if ($db->getSchemaBuilder()->hasTable($table)) {
                $count += $this->convertTable($db, $table, $isFailed, $apply);
            }
        }

        $this->info(\sprintf('%d legacy Freeform queue %s %s.', $count, 1 === $count ? 'entry' : 'entries', $apply ? 'converted' : 'found'));

        return self::SUCCESS;
    }

    private function convertTable(Connection $db, string $table, bool $isFailed, bool $apply): int
    {
        $convert = static function () use ($db, $table, $isFailed, $apply): int {
            $columns = $isFailed ? ['id', 'payload'] : ['id', 'payload', 'reserved_at'];
            $rows = $db->table($table)->select($columns)->where('payload', 'like', '%LegacyJobWrapper%');
            if ($apply) {
                $rows->lockForUpdate();
            }

            $count = 0;
            foreach ($rows->lazyById() as $row) {
                $payload = LegacyQueuePayload::convert($row->payload);
                if (null === $payload) {
                    continue;
                }

                if ($apply) {
                    if (null !== ($row->reserved_at ?? null)) {
                        throw new \RuntimeException(\sprintf('Job %d in %s is reserved. Let the worker finish before converting this queue.', $row->id, $table));
                    }
                    $db->table($table)->where('id', $row->id)->update(['payload' => $payload]);
                }

                ++$count;
            }

            return $count;
        };

        return $apply ? $db->transaction($convert) : $convert();
    }
}
