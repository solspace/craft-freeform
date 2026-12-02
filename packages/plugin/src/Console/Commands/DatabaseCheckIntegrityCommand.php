<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\DatabaseController;
use Solspace\Freeform\Console\Commands\Concerns\CreatesDatabaseTools;
use Solspace\Freeform\Console\Commands\Concerns\PrintsConsoleBanner;

/**
 * Craft 6 controller for Yii {@see DatabaseController::actionCheckIntegrity()}.
 */
class DatabaseCheckIntegrityCommand extends Command
{
    use CraftCommand;
    use CreatesDatabaseTools;
    use PrintsConsoleBanner;

    protected $signature = 'freeform:database:check-integrity
        {--apply : Ignored; this action is always read-only}
        {--dry-run : Ignored; this action is always read-only}
    ';

    protected $description = 'Reports Freeform schema issues, orphaned records, and unprotected duplicates (read-only).';

    protected $aliases = ['freeform/database/check-integrity'];

    public function handle(): int
    {
        $this->banner('Freeform Database Integrity');
        $this->line('Read-only check: no Freeform data or schema will be changed.');
        $issues = 0;

        try {
            foreach ($this->createIntegrity()->inspect() as $issue) {
                ++$issues;
                $this->line('SCHEMA: '.$issue['relationship'].' — '.$issue['message']);
            }
            $repair = $this->createRepair();
            foreach ($repair->getDefinitions() as $definition) {
                $result = $repair->inspect($definition);
                if ('ok' !== $result['status']) {
                    ++$issues;
                    $this->line(strtoupper($result['status']).': '.$definition[1].' ('.implode(', ', (array) $definition[2]).') — '.$result['message'].' Orphaned rows: '.$result['orphanCount']);
                }
            }
            $scan = $this->createScan();
            foreach ($scan->getTasks() as $task) {
                $cursor = 0;
                $maxId = null;
                $affected = 0;
                do {
                    $result = $scan->scanTask($task, $cursor, $maxId);
                    $cursor = $result['cursor'];
                    $maxId = $result['maxId'];
                    $affected += $result['affected'];
                } while (!$result['complete']);

                if ($affected || $result['error']) {
                    ++$issues;
                    $label = $task['table'].(isset($task['columns']) ? ' ('.implode(', ', $task['columns']).')' : '');
                    $this->line(strtoupper($task['type']).': '.$label.' — '.($result['error'] ?? $affected.' affected rows'));
                }
            }
        } catch (\Throwable $exception) {
            $this->error('The integrity check could not be completed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->line('Issues reported: '.$issues);
        $this->line('Counts are per table or constraint and must not be added as distinct submissions.');

        return $issues ? self::FAILURE : self::SUCCESS;
    }
}
