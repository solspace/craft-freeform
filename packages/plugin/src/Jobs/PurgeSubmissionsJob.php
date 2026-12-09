<?php

namespace Solspace\Freeform\Jobs;

use Solspace\Freeform\Freeform;

class PurgeSubmissionsJob extends FreeformJob
{
    public $age;
    public ?array $formIds = null;

    public function execute($queue): void
    {
        Freeform::getInstance()->submissions->purgeSubmissions($this->age, $this->formIds);
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Purging Old Submissions');
    }
}
