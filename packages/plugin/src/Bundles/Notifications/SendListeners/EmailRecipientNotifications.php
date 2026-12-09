<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Bundles\Notifications\SendListeners;

use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Components\Recipients\Recipient;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField;

class EmailRecipientNotifications extends NotificationListener
{
    public function __construct(
        private NotificationsProvider $notificationsProvider,
        private FreeformQueueHandler $queueHandler,
        private RuleValidator $ruleValidator,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SendNotificationsEvent::class, [$this, 'sendToRecipients'])
        ;
    }

    public function sendToRecipients(SendNotificationsEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $form = $event->getForm();
        if ($form->isDisabled()->emailFieldNotifications) {
            return;
        }

        $notifications = $this->notificationsProvider->getByFormAndClass($form, EmailField::class);
        if (!$notifications) {
            return;
        }

        $submission = $event->getSubmission();
        $postedData = $submission->getFormFieldValues();

        foreach ($notifications as $notification) {
            $field = $form->get($notification->getField());
            if (!$field) {
                continue;
            }

            if ($this->ruleValidator->isFieldHidden($form, $field)) {
                continue;
            }

            $recipient = $field->getValue();

            if (empty($recipient)) {
                continue;
            }

            $notificationTemplate = $notification->getTemplate();

            $recipientCollection = new RecipientCollection();
            $recipientCollection->add(new Recipient($recipient));

            $prepared = $this->getProcessedRecipientsAndTemplate($event, $notification, $recipientCollection, $notificationTemplate);
            if (!$prepared) {
                continue;
            }
            [$recipientCollection, $notificationTemplate] = $prepared;

            $this->queueHandler->executeNotificationJob(
                new SendNotificationsJob([
                    'formId' => $form->getId(),
                    'submissionId' => $submission->id,
                    'submissionIp' => $submission->ip,
                    'siteId' => $event->getSiteId(),
                    'postedData' => $postedData,
                    'recipients' => $recipientCollection,
                    'template' => $notificationTemplate,
                    'notificationType' => EmailField::class,
                    'notificationId' => $notification->getId(),
                ])
            );
        }
    }
}
