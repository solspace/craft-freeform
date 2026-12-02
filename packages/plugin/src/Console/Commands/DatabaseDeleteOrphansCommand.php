<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\DatabaseController;
use Solspace\Freeform\Console\Commands\Concerns\CreatesDatabaseTools;
use Solspace\Freeform\Console\Commands\Concerns\PrintsConsoleBanner;

/**
 * Craft 6 controller for Yii {@see DatabaseController::actionDeleteOrphans()}.
 */
class DatabaseDeleteOrphansCommand extends Command
{
    use CraftCommand;
    use CreatesDatabaseTools;
    use PrintsConsoleBanner;

    protected $signature = 'freeform:database:delete-orphans
        {--apply : Permanently delete orphaned rows}
        {--dry-run : Inspect without writing, even when --apply is supplied}
    ';

    protected $description = 'Previews orphaned Freeform data. Use --apply to permanently delete them.';

    protected $aliases = ['freeform/database/delete-orphans'];

    public function handle(): int
    {
        $write = $this->option('apply') && !$this->option('dry-run');
        $this->banner('Freeform Orphan Cleanup');
        $this->line($write ? 'Permanently deleting orphaned Freeform data.' : 'Dry run: no database changes will be made.');

        try {
            $results = $this->createCleanup()->run($write);
        } catch (\Throwable $e) {
            $this->error('Orphan cleanup could not be completed. No cleanup changes were committed: '.$e->getMessage());

            return self::FAILURE;
        }

        $deleted = $cleared = 0;
        foreach ($results as $result) {
            $deleted += $result['deleted'];
            $cleared += $result['cleared'];
            if ($result['deleted'] || $result['cleared']) {
                $this->line($result['table'].': '.$result['deleted'].($write ? ' rows deleted; ' : ' rows to delete; ')
                    .$result['cleared'].($write ? ' references cleared.' : ' references to clear.'));
            }
        }
        $this->newLine();
        $this->line(($write ? 'Deleted rows: ' : 'Rows to delete: ').$deleted);
        $this->line(($write ? 'Cleared references: ' : 'References to clear: ').$cleared);

        if (!$write && ($deleted || $cleared)) {
            $this->newLine();
            $this->line('Back up the database and pause site writes before applying this permanent cleanup:');
            $this->line('php craft freeform/database/delete-orphans --apply=1');
        }
        $this->newLine();
        $this->line('After cleanup, check and restore missing keys with: php craft freeform/database/repair-foreign-keys --apply=1');

        return !$write && ($deleted || $cleared) ? self::FAILURE : self::SUCCESS;
    }
}
