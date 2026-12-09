<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Console\Commands\Concerns\HandlesPurgeScope;
use Solspace\Freeform\Freeform;

class PurgeUnfinalizedAssetsCommand extends Command
{
    use CraftCommand;
    use HandlesPurgeScope;

    protected $signature = 'freeform:purge:unfinalized-assets
        {--age-in-minutes= : Age of unfinalized assets in minutes to purge}
        {--m= : Alias for --age-in-minutes}
        {--all : Purge uploads of any age after interactive confirmation}
    ';

    protected $description = 'Removes unfinalized Freeform assets based on the specified age.';

    protected $aliases = ['freeform/purge/unfinalized-assets'];

    public function handle(): int
    {
        try {
            $age = $this->purgeAge('age-in-minutes', 'm');
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $files = Freeform::getInstance()->files;
        if (null === $age) {
            $count = $files->countUnfinalizedAssets();
            if (!$count) {
                $this->info('No unfinalized Freeform uploads found.');

                return self::SUCCESS;
            }
            if (!$this->confirmPurge(number_format($count).' unfinalized uploads across the site')) {
                return self::FAILURE;
            }
        } else {
            $this->info("Purging unfinalized uploads at least {$age} minutes old...");
        }

        $assets = $files->cleanUpUnfinalizedAssets($age, all: null === $age);
        $this->info("Purged {$assets} assets");

        return self::SUCCESS;
    }
}
