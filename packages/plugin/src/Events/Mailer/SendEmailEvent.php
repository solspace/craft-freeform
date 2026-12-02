<?php

namespace Solspace\Freeform\Events\Mailer;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Notifications\NotificationInterface;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeSendEmailEvent} and {@see AfterSendEmailEvent}.
 * Set `$event->isValid = false` in a before-send listener to cancel the email.
 */
class SendEmailEvent extends CancelableEvent
{
    public function __construct(
        private CraftMessageAdapter $message,
        private Form $form,
        private NotificationTemplate $notification,
        private array $fieldValues,
        private ?Submission $submission = null,
        private ?NotificationInterface $notificationRecord = null,
    ) {}

    public function fields(): array
    {
        return ['isValid', 'message', 'form', 'notification', 'fieldValues', 'submission'];
    }

    /**
     * Creates a new event of the given phase class carrying over this event's state.
     *
     * @template T of SendEmailEvent
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function toPhase(string $class): self
    {
        if (!is_a($class, self::class, true)) {
            throw new \InvalidArgumentException(\sprintf('%s must extend %s.', $class, self::class));
        }

        $phase = new $class(
            $this->message,
            $this->form,
            $this->notification,
            $this->fieldValues,
            $this->submission,
            $this->notificationRecord,
        );
        $phase->isValid = $this->isValid;

        return $phase;
    }

    public function getMessage(): CraftMessageAdapter
    {
        return $this->message;
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getNotification(): NotificationTemplate
    {
        return $this->notification;
    }

    public function getFieldValues(): array
    {
        return $this->fieldValues;
    }

    public function getSubmission(): ?Submission
    {
        return $this->submission;
    }

    public function getNotificationRecord(): ?NotificationInterface
    {
        return $this->notificationRecord;
    }
}
