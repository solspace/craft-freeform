<?php

namespace Solspace\Freeform\Jobs;

use CraftCms\Cms\Support\Facades\Elements;
use Solspace\Freeform\Bundles\Form\SpamControl\SpamControl;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Events\Forms\AfterAsyncSpamValidationEvent;
use Solspace\Freeform\Events\Integrations\ProcessPostedValuesEvent;
use Solspace\Freeform\Events\Submissions\SubmitEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Services\MollieSubmissionPayments;
use Solspace\Freeform\Library\Activity\SpamChecks;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\Types\SpamBlocking\AsyncSpamBlockingIntegrationInterface;

class ProcessSpamValidationJob extends FreeformJob implements AiFieldsJobInterface
{
    public ?int $formId = null;
    public ?int $submissionId = null;
    public array $postedData = [];
    public bool $displayErrors = false;

    public function execute($queue): void
    {
        $freeform = Freeform::getInstance();
        $integrationProvider = app(FormIntegrationsProvider::class);
        $spamControl = app(SpamControl::class);

        $form = $freeform->forms->getFormById($this->formId);
        if (!$form) {
            return;
        }

        $submission = $this->submissionId
            ? $freeform->submissions->getSubmissionById($this->submissionId)
            : null;

        if (!$submission) {
            return;
        }

        $form->setSubmission($submission);

        $event = app(FreeformDispatcher::class)->dispatch(
            new ProcessPostedValuesEvent($form, $submission, $this->postedData),
        );

        $form->valuesFromArray($event->getValues());

        $originalIsSpam = $form->isMarkedAsSpam();

        $integrations = $integrationProvider->getForForm($form, AsyncSpamBlockingIntegrationInterface::class);
        foreach ($integrations as $integration) {
            $integration->validate($form, $this->displayErrors);
        }

        if ($form->isMarkedAsSpam()) {
            $freeform->activity->recordForForm('spam', $form, SpamChecks::metadata($form->getSpamReasons()));
            $submission->isSpam = true;
            if (Elements::saveElement($submission, false, false, true)) {
                $spamControl->persistSpamReasons(new SubmitEvent($form, $submission));
            }

            if (!$originalIsSpam) {
                $form->removeMarkedAsSpam();
            }

            return;
        }

        // Only run outbound side effects here when the form opted into holding them.
        if (!$integrationProvider->shouldDeferPostProcessForAsyncSpam($form)) {
            return;
        }

        $form->markAsyncSpamValidated();
        app(MollieSubmissionPayments::class)->recordSpamCheck($form, $submission);
        $freeform->submissions->postProcessSubmission($form, $submission);

        app(FreeformDispatcher::class)->dispatch(new AfterAsyncSpamValidationEvent($form));
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Processing Spam Validation');
    }
}
