<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\PurgeController;
use Solspace\Freeform\Freeform;

/**
 * Craft 6 controller for Yii {@see PurgeController::actionUnfinalizedAssets()}.
 */
class PurgeUnfinalizedAssetsCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:purge:unfinalized-assets
        {--age-in-minutes= : Age of unfinalized assets in minutes to purge}
        {--m= : Alias for --age-in-minutes}
    ';

    protected $description = 'Removes unfinalized Freeform assets based on the specified age.';

    protected $aliases = ['freeform/purge/unfinalized-assets'];

    public function handle(): int
    {
        $age = $this->resolveMinutes();
        if (null === $age) {
            return self::INVALID;
        }

        $this->info("Purging unfinalized assets which are at least {$age} minutes old...");

        $assets = Freeform::getInstance()->files->cleanUpUnfinalizedAssets($age);
        $this->info("Purged {$assets} assets");

        return self::SUCCESS;
    }

    private function resolveMinutes(): ?int
    {
        $minutes = $this->option('age-in-minutes') ?? $this->option('m');
        if (!is_numeric($minutes)) {
            $this->error('--age-in-minutes [-m] parameter not specified or is empty');

            return null;
        }

        $minutes = (int) $minutes;
        if ($minutes <= 0) {
            $this->error(\sprintf('--age-in-minutes [-m] must be greater than 0. You specified %s', $this->option('age-in-minutes') ?? $this->option('m')));

            return null;
        }

        return $minutes;
    }
}
