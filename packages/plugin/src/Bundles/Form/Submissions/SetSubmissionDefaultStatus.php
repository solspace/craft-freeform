<?php

namespace Solspace\Freeform\Bundles\Form\Submissions;

use Solspace\Freeform\Events\Forms\CreateSubmissionEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class SetSubmissionDefaultStatus extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CreateSubmissionEvent::class, [$this, 'setStatusId'])
        ;
    }

    public function setStatusId(CreateSubmissionEvent $event): void
    {
        $form = $event->getForm();
        $submission = $event->getSubmission();

        $submission->statusId = $form->getSettings()->getGeneral()->defaultStatus;
    }
}
