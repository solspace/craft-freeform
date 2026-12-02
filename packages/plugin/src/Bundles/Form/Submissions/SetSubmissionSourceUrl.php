<?php

namespace Solspace\Freeform\Bundles\Form\Submissions;

use Solspace\Freeform\Events\Forms\CreateSubmissionEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class SetSubmissionSourceUrl extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CreateSubmissionEvent::class, [$this, 'setSourceUrl'])
        ;
    }

    public function setSourceUrl(CreateSubmissionEvent $event): void
    {
        if (app()->runningInConsole()) {
            return;
        }

        $submission = $event->getSubmission();
        $sourceUrl = request()->headers->get('referer') ?: request()->input(Form::SOURCE_URL_KEY);

        if ($sourceUrl) {
            if (false === filter_var($sourceUrl, \FILTER_VALIDATE_URL)) {
                $sourceUrl = null;
            }
        }

        $submission->sourceUrl = $sourceUrl ?: null;
    }
}
