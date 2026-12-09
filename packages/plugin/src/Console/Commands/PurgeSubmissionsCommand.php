<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Console\Commands\Concerns\HandlesPurgeScope;
use Solspace\Freeform\Freeform;

class PurgeSubmissionsCommand extends Command
{
    use CraftCommand;
    use HandlesPurgeScope;

    protected $signature = 'freeform:purge:submissions
        {--age-in-days= : Age of submissions in days to purge}
        {--d= : Alias for --age-in-days}
        {--form= : Limit the purge to a form handle or ID}
        {--f= : Alias for --form}
        {--all : Purge records of any age after interactive confirmation}
    ';

    protected $description = 'Removes Freeform submissions and associated uploads.';

    protected $aliases = ['freeform/purge/submissions'];

    public function handle(): int
    {
        try {
            $age = $this->purgeAge('age-in-days', 'd');
            [$formId, $scope] = $this->purgeFormScope();
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $formIds = null === $formId ? null : [$formId];
        $service = Freeform::getInstance()->submissions;
        if (null === $age) {
            $count = $service->countPurgeableSubmissions($formIds);
            if (!$count) {
                $this->info("No matching submissions found {$scope}.");

                return self::SUCCESS;
            }
            if (!$this->confirmPurge(number_format($count)." matching submissions {$scope} and their uploads")) {
                return self::FAILURE;
            }
        } else {
            $this->info("Purging submissions at least {$age} days old {$scope}...");
        }

        [$submissions, $assets] = $service->purgeSubmissions($age, $formIds, all: null === $age);
        $this->info("Purged {$submissions} submissions");
        $this->info("Purged {$assets} assets");

        return self::SUCCESS;
    }
}
