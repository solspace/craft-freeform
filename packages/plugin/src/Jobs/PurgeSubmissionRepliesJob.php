<?php

namespace Solspace\Freeform\Jobs;

use craft\queue\BaseJob;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\SubmissionReplyService;

class PurgeSubmissionRepliesJob extends BaseJob
{
    public function execute($queue): void
    {
        (new SubmissionReplyService())->purgeExpiredReplies();
    }

    protected function defaultDescription(): ?string
    {
        return Freeform::t('Freeform: Purging Old Submission Replies');
    }
}
