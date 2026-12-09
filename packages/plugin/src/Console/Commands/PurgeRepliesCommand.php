<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Console\Commands\Concerns\HandlesPurgeScope;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\SubmissionReplyService;

class PurgeRepliesCommand extends Command
{
    use CraftCommand;
    use HandlesPurgeScope;

    protected $signature = 'freeform:purge:replies
        {--age-in-days= : Age of sent replies in days to purge}
        {--d= : Alias for --age-in-days}
        {--form= : Limit the purge to a form handle or ID}
        {--f= : Alias for --form}
        {--all : Purge replies of any age after interactive confirmation}
    ';

    protected $description = 'Removes Freeform sent reply history while preserving replied status.';

    protected $aliases = ['freeform/purge/replies'];

    public function handle(SubmissionReplyService $replies): int
    {
        if (!Freeform::getInstance()->isPro()) {
            $this->error('Purging saved replies requires Freeform Pro.');

            return self::FAILURE;
        }

        try {
            $age = $this->purgeAge('age-in-days', 'd', maximum: 36500);
            [$formId, $scope] = $this->purgeFormScope();
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        if (null === $age) {
            $count = $replies->countSentReplies($formId);
            if (!$count) {
                $this->info("No matching sent replies found {$scope}.");

                return self::SUCCESS;
            }
            if (!$this->confirmPurge(number_format($count)." sent replies {$scope}")) {
                return self::FAILURE;
            }
        } else {
            $this->info("Purging replies sent at least {$age} days ago {$scope}...");
        }

        $count = $replies->purgeReplies($age, $formId);
        $this->info("Purged {$count} replies");

        return self::SUCCESS;
    }
}
