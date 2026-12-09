<?php

namespace Solspace\Freeform\Integrations\Single\UrlParameterTracking\EventListeners;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Events\Submissions\AfterSubmitEvent;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\Services\UrlParameterTrackingResolver;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class UrlParameterTrackingTrigger extends FeatureBundle
{
    public function __construct(
        private UrlParameterTrackingResolver $resolver,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitEvent::class, [$this, 'onStoreSubmission'])
        ;
    }

    public function onStoreSubmission(AfterSubmitEvent $event): void
    {
        $form = $event->getForm();
        $submission = $event->getSubmission();

        $trackedParameters = $this->resolver->resolveForForm($form);
        if (empty($trackedParameters)) {
            return;
        }

        $rows = [];
        foreach ($trackedParameters as $name => $value) {
            $rows[] = [
                'submissionId' => $submission->getId(),
                'name' => $name,
                'value' => $value,
            ];
        }

        DB::table('freeform_submissions_tracking_parameters')->insert($rows);
    }
}
