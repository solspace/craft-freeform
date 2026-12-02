<?php

namespace Solspace\Freeform\Jobs;

use Solspace\Freeform\Freeform;

class PurgeSpamJob extends FreeformJob
{
    public $age;

    public function execute($queue): void
    {
        Freeform::getInstance()->spamSubmissions->purgeSubmissions($this->age);
        $this->setProgress(100);
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Purging Old Spam Submissions');
    }
}
