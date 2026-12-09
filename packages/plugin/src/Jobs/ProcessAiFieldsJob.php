<?php

namespace Solspace\Freeform\Jobs;

use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\SendDeferredConditionalNotificationsEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ProcessAiFieldsJob extends FreeformJob implements AiFieldsJobInterface
{
    public const EVENT_SEND_CONDITIONAL_NOTIFICATIONS = 'send-conditional-notifications';

    public ?int $formId = null;
    public ?int $siteId = null;
    public ?int $submissionId = null;
    public array $postedData = [];

    /** @var int[] */
    public array $conditionalNotificationIds = [];

    public function execute($queue): void
    {
        $freeform = Freeform::getInstance();
        $originalSite = Sites::getCurrentSite();
        $originalLanguage = app()->getLocale();
        $site = $this->siteId ? Sites::getSiteById($this->siteId) : null;

        try {
            if ($site) {
                Sites::setCurrentSite($site);
                app()->setLocale($site->language);
            }

            $submission = $freeform->submissions->getSubmissionById($this->submissionId);
            if (!$submission || $submission->isSpam || $submission->formId !== $this->formId) {
                return;
            }

            $form = $freeform->forms->getFormById($this->formId, $site?->handle)
                ?? $freeform->forms->getFormById($this->formId);
            if (!$form) {
                return;
            }

            $form->setSubmission($submission);
            $form->valuesFromSubmission($submission);
            $form->valuesFromArray($this->postedData);
            $this->executeForSubmission($form, $submission);

            if ($this->conditionalNotificationIds) {
                app(FreeformDispatcher::class)->dispatch(new SendDeferredConditionalNotificationsEvent(
                    $form,
                    $submission,
                    $freeform->mailer,
                    $site?->id ?? $submission->siteId ?? $originalSite->id,
                    conditionalNotificationIds: $this->conditionalNotificationIds,
                ));
            }
        } finally {
            Sites::setCurrentSite($originalSite);
            app()->setLocale($originalLanguage);
        }
    }

    public function executeForSubmission(Form $form, Submission $submission): void
    {
        Freeform::getInstance()->ai->processAiFields($form, $submission);
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Processing AI Fields');
    }
}
