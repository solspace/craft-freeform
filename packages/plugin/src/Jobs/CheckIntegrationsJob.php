<?php

namespace Solspace\Freeform\Jobs;

use CraftCms\Cms\Queue\Job;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\Integrations\ScheduledConnectionChecks;

class CheckIntegrationsJob extends Job
{
    public int $timeout = 600;
    public int $tries = 1;

    public function __construct(public string $token)
    {
        parent::__construct();
    }

    public function handle(ScheduledConnectionChecks $checks): void
    {
        $checks->checkBatch($this->token);
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Checking integration connections');
    }
}
