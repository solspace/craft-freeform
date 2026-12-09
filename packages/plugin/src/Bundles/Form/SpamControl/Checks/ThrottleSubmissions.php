<?php

namespace Solspace\Freeform\Bundles\Form\SpamControl\Checks;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Models\Settings;

class ThrottleSubmissions extends AbstractCheck
{
    public function handleCheck(ValidationEvent $event): void
    {
        $throttleCount = (int) $this->getSettings()->submissionThrottlingCount;

        if (Settings::THROTTLING_TIME_FRAME_MINUTES === $this->getSettings()->submissionThrottlingTimeFrame) {
            $interval = 'minutes';
        } else {
            $interval = 'seconds';
        }

        if (!$throttleCount) {
            return;
        }

        $form = $event->getForm();

        $date = new \DateTime("-1 {$interval}", new \DateTimeZone('UTC'));
        $date = $date->format('Y-m-d H:i:s');

        $submissionCount = (int) DB::table('freeform_submissions as s')
            ->join('elements as e', 'e.id', '=', 's.id')
            ->where('s.formId', $form->getId())
            ->where('s.dateCreated', '>', $date)
            ->whereNull('e.dateDeleted')
            ->count('s.id')
        ;

        if ($throttleCount <= $submissionCount) {
            $form->addError(Freeform::t('There was an error processing your submission. Please try again later.'));
        }
    }
}
