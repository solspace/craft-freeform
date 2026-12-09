<?php

namespace Solspace\Freeform\Jobs;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\BackgroundFormMergeService;

class FormMergeJob extends FreeformJob
{
    public int $mergeId;

    public function execute($queue): void
    {
        app(BackgroundFormMergeService::class)->execute($this->mergeId);
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Process background form merge');
    }
}
