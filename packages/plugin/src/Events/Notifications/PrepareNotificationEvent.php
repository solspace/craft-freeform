<?php

namespace Solspace\Freeform\Events\Notifications;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}
 * so listeners can alter the template and recipients of a notification before it is sent.
 * Listeners receive every notification type; use {@see getNotification()} to filter.
 *
 * Replaces the legacy `NotificationInterface::PREPARE_NOTIFICATION` Yii event.
 */
class PrepareNotificationEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private NotificationInterface $notification,
        private ?RecipientCollection $recipients,
        private ?NotificationTemplate $template = null,
    ) {}

    public function fields(): array
    {
        return ['form', 'notification', 'recipients', 'template'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getNotification(): NotificationInterface
    {
        return $this->notification;
    }

    public function getTemplate(): ?NotificationTemplate
    {
        return $this->template;
    }

    public function setTemplate(?NotificationTemplate $template): void
    {
        $this->template = $template;
    }

    public function getRecipients(): RecipientCollection
    {
        return $this->recipients ?? new RecipientCollection();
    }

    public function setRecipients(RecipientCollection $recipients): void
    {
        $this->recipients = $recipients;
    }
}
