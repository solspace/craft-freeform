<?php

namespace Solspace\Freeform\Jobs;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\SubmissionReplyService;

class PurgeSubmissionRepliesJob extends FreeformJob
{
    public function execute($queue): void
    {
        app(SubmissionReplyService::class)->purgeExpiredReplies();
        $this->setProgress(100);
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Purging Old Submission Replies');
    }
}
