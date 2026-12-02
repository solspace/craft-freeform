<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\SubmissionsController;
use Solspace\Freeform\Form\Managers\ContentFixManager;

/**
 * Craft 6 controller for Yii {@see SubmissionsController::actionFixTableNames()}.
 */
class SubmissionsFixTableNamesCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:submissions:fix-table-names';

    protected $description = 'Fixes Freeform submission content table names.';

    protected $aliases = ['freeform/submissions/fix-table-names'];

    public function handle(): int
    {
        $this->info('Fixing submission table names...');

        $manager = new ContentFixManager();

        $manager->onRename = function (string $table, string $oldTable, string $newTable) {
            $this->info("Renaming table {$oldTable} to {$newTable}");
        };

        $manager->onNotFound = function (string $table) {
            $this->warn("Could not find form handle for submission table {$table}");
        };

        $count = $manager->fixTableNames();

        $this->info($count.' submission table names fixed.');

        return self::SUCCESS;
    }
}
