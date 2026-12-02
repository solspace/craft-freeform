<?php

namespace Solspace\Freeform\Jobs;

use craft\queue\BaseJob;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use yii\base\Event;

class ProcessAiFieldsJob extends BaseJob implements AiFieldsJobInterface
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
        $sites = \Craft::$app->getSites();
        $originalSiteId = $sites->getCurrentSite()->id;
        $originalLanguage = \Craft::$app->language;
        $site = $this->siteId ? $sites->getSiteById($this->siteId) : null;

        try {
            if ($site) {
                $sites->setCurrentSite($site->id);
                \Craft::$app->language = $site->language;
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
                Event::trigger($this, self::EVENT_SEND_CONDITIONAL_NOTIFICATIONS, new SendNotificationsEvent(
                    $form,
                    $submission,
                    $freeform->mailer,
                    $site?->id ?? $submission->siteId ?? $originalSiteId,
                    conditionalNotificationIds: $this->conditionalNotificationIds,
                ));
            }
        } finally {
            $sites->setCurrentSite($originalSiteId);
            \Craft::$app->language = $originalLanguage;
        }
    }

    public function executeForSubmission(Form $form, Submission $submission): void
    {
        Freeform::getInstance()->ai->processAiFields($form, $submission);
    }

    protected function defaultDescription(): ?string
    {
        return Freeform::t('Freeform: Processing AI Fields');
    }
}
