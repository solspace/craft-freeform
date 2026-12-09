<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\Jobs;

use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Query;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformJob;

class FormMonitorCleanupJob extends FreeformJob
{
    public function execute($queue): void
    {
        $date = new \DateTime('-1 days');
        $date->setTimezone(new \DateTimeZone('UTC'));

        $dateColumn = Submission::TABLE_STD.'.dateCreated';
        $requestColumn = Submission::TABLE_STD.'.requestId';

        $query = Submission::find()
            ->isHidden(true)
            ->where($dateColumn, '<', Query::prepareDateForDb($date))
            ->whereNotNull($requestColumn)
        ;

        if (!$query->exists()) {
            return;
        }

        foreach ($query->batch() as $submissions) {
            foreach ($submissions as $submission) {
                Elements::deleteElement($submission, true);
            }
        }
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Clean-up Form Monitor data');
    }
}
