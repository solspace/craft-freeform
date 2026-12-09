<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\DatabaseController;
use Solspace\Freeform\Console\Commands\Concerns\CreatesDatabaseTools;
use Solspace\Freeform\Console\Commands\Concerns\PrintsConsoleBanner;

/**
 * Craft 6 controller for Yii {@see DatabaseController::actionRepairForeignKeys()}.
 */
class DatabaseRepairForeignKeysCommand extends Command
{
    use CraftCommand;
    use CreatesDatabaseTools;
    use PrintsConsoleBanner;

    protected $signature = 'freeform:database:repair-foreign-keys
        {--apply : Restore missing foreign keys}
        {--dry-run : Inspect without writing, even when --apply is supplied}
    ';

    protected $description = 'Checks Freeform foreign keys and orphaned rows. Use --apply to restore missing keys.';

    protected $aliases = ['freeform/database/repair-foreign-keys'];

    public function handle(): int
    {
        $write = $this->option('apply') && !$this->option('dry-run');
        $this->banner('Freeform Database Integrity');
        $this->line($write ? 'Restoring missing foreign keys.' : 'Dry run: no database changes will be made.');
        $this->line('Orphan counts are per relationship and may include the same row more than once.');
        $this->newLine();

        $repair = $this->createRepair();
        $counts = ['ok' => 0, 'missing' => 0, 'restored' => 0, 'blocked' => 0, 'conflict' => 0, 'failed' => 0];

        try {
            $definitions = $repair->getDefinitions();
        } catch (\Throwable $e) {
            $this->error('Could not read the Freeform schema: '.$e->getMessage());

            return self::FAILURE;
        }

        foreach ($definitions as $definition) {
            [, $table, $columns, $reference, $referenceColumns] = $definition;
            $label = $table.' ('.implode(', ', (array) $columns).') -> '.$reference.' ('.implode(', ', (array) $referenceColumns).')';

            try {
                $result = $repair->inspect($definition);
                $status = $result['status'];
                if ($write && 'missing' === $status) {
                    $repair->restore($definition);
                    $status = 'restored';
                    $result['message'] = 'The missing key has been restored.';
                }

                ++$counts[$status];
                if ('ok' !== $status) {
                    $this->line(strtoupper($status).': '.$label);
                    $this->line('  '.$result['message'].' Orphaned rows: '.$result['orphanCount']);
                }
            } catch (\Throwable $e) {
                ++$counts['failed'];
                $this->error('FAILED: '.$label.' — '.$e->getMessage());
            }
        }

        $this->newLine();
        $this->line('Relationships checked: '.\count($definitions));
        foreach ($counts as $label => $count) {
            $this->line(ucfirst($label).': '.$count);
        }

        if (!$write && $counts['missing']) {
            $this->newLine();
            $this->line('To restore unblocked missing keys, run: php craft freeform/database/repair-foreign-keys --apply=1');
        }

        if ($counts['blocked'] || $counts['conflict']) {
            $this->newLine();
            $this->line('Review the reported data/schema issues with your developer before retrying. No orphaned data has been deleted.');
            $this->line('To preview orphan cleanup, run: php craft freeform/database/delete-orphans --dry-run=1');
        }

        return $counts['missing'] || $counts['blocked'] || $counts['conflict'] || $counts['failed']
            ? self::FAILURE
            : self::SUCCESS;
    }
}
