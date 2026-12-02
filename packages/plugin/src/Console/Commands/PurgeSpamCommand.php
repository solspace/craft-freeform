<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\PurgeController;
use Solspace\Freeform\Freeform;

/**
 * Craft 6 controller for Yii {@see PurgeController::actionSpam()}.
 */
class PurgeSpamCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:purge:spam
        {--age-in-days= : Age of spam submissions in days to purge}
        {--d= : Alias for --age-in-days}
    ';

    protected $description = 'Removes old Freeform spam submissions based on the specified age.';

    protected $aliases = ['freeform/purge/spam'];

    public function handle(): int
    {
        $age = $this->resolveDays();
        if (null === $age) {
            return self::INVALID;
        }

        $this->info("Purging spam submissions which are at least {$age} days old...");

        [$submissions, $assets] = Freeform::getInstance()->spamSubmissions->purgeSubmissions($age);
        $this->info("Purged {$submissions} submissions");
        $this->info("Purged {$assets} assets");

        return self::SUCCESS;
    }

    private function resolveDays(): ?int
    {
        $days = $this->option('age-in-days') ?? $this->option('d');
        if (!is_numeric($days)) {
            $this->error('--age-in-days [-d] parameter not specified or is empty');

            return null;
        }

        $days = (int) $days;
        if ($days <= 0) {
            $this->error(\sprintf('--age-in-days [-d] must be greater than 0. You specified %s', $this->option('age-in-days') ?? $this->option('d')));

            return null;
        }

        return $days;
    }
}
