<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\Fix\TitleFixMigration;
use Solspace\Freeform\Commands\SubmissionsController;

/**
 * Craft 6 controller for Yii {@see SubmissionsController::actionFixTitles()}.
 */
class SubmissionsFixTitlesCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:submissions:fix-titles';

    protected $description = 'Fixes Freeform submission titles.';

    protected $aliases = ['freeform/submissions/fix-titles'];

    public function handle(): int
    {
        $this->info('Fixing submission titles...');

        (new TitleFixMigration())->run();

        $this->info('Submission titles fixed.');

        return self::SUCCESS;
    }
}
