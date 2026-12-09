<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Jobs\ProcessAiFieldsJob;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\MailerService;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class SendNotificationsEvent extends CancelableEvent
{
    public function __construct(
        private Form $form,
        private Submission $submission,
        private MailerService $mailer,
        private ?int $siteId = null,
        private ?ProcessAiFieldsJob $deferredAiFieldsJob = null,
        private ?array $conditionalNotificationIds = null,
    ) {}

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getSubmission(): Submission
    {
        return $this->submission;
    }

    public function getFields(): FieldCollection
    {
        return $this->form->getFields();
    }

    public function getMailer(): MailerService
    {
        return $this->mailer;
    }

    public function getSiteId(): ?int
    {
        return $this->siteId;
    }

    public function getDeferredAiFieldsJob(): ?ProcessAiFieldsJob
    {
        return $this->deferredAiFieldsJob;
    }

    /** @return null|int[] */
    public function getConditionalNotificationIds(): ?array
    {
        return $this->conditionalNotificationIds;
    }
}
