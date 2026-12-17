<?php

namespace Solspace\Freeform\Services;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\Ai\AiService;

class SubmissionProcessingService
{
    public function __construct(private AiService $aiService) {}

    public function process(Form $form, Submission $submission): void
    {
        if ($submission->isSpam || $form->isMarkedAsSpam()) {
            return;
        }

        // Do not publish any outbound jobs until the AI step has completed.
        // Queue priorities cannot establish dependencies across multiple workers.
        if (!app(MollieSubmissionPayments::class)->claimDispatch($form, $submission)) {
            return;
        }

        if (!$form->isDisabled()->api) {
            $this->aiService->processAiFields($form, $submission);
        }

        $event = new ProcessSubmissionEvent($form, $submission);

        try {
            app(FreeformDispatcher::class)->dispatch($event);
        } finally {
            $event->enqueueDeferredAiFields();
        }
    }
}
