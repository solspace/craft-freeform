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
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Components\Recipients\Recipient;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\Types\Dynamic\Dynamic;

class DynamicRecipients extends NotificationListener
{
    public function __construct(
        private NotificationsProvider $notificationsProvider,
        private FreeformQueueHandler $queueHandler,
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
        if ($form->isDisabled()->userSelectNotifications) {
            return;
        }

        $notifications = $this->notificationsProvider->getByFormAndClass($form, Dynamic::class);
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

            $value = $field->getValue();
            if (!\is_array($value)) {
                $value = [$value];
            }

            $defaultTemplate = $notification->getTemplate();
            $defaultRecipients = $notification->getRecipients();

            $recipientMapping = $notification->getRecipientMapping();
            foreach ($value as $selectedValue) {
                $mapping = $recipientMapping->getMappingByValue($selectedValue);

                $template = $defaultTemplate;
                $recipients = $defaultRecipients;
                if ($mapping) {
                    $template = $mapping->getTemplate() ?? $template;
                    $recipients = $mapping->getRecipients()->count() ? $mapping->getRecipients() : $recipients;
                }

                if (!$recipients->count() && filter_var($selectedValue, \FILTER_VALIDATE_EMAIL)) {
                    $valueRecipients = new RecipientCollection();
                    $valueRecipients->add(new Recipient($selectedValue));
                    $recipients = $valueRecipients;
                }

                $prepared = $this->getProcessedRecipientsAndTemplate(
                    $event,
                    $notification,
                    $recipients,
                    $template,
                    reportMissingRecipients: null !== $mapping || $defaultRecipients->count() > 0,
                );
                if (!$prepared) {
                    continue;
                }
                [$recipients, $template] = $prepared;

                $this->queueHandler->executeNotificationJob(
                    new SendNotificationsJob([
                        'formId' => $form->getId(),
                        'submissionId' => $submission->id,
                        'submissionIp' => $submission->ip,
                        'siteId' => $event->getSiteId(),
                        'postedData' => $postedData,
                        'recipients' => $recipients,
                        'template' => $template,
                        'notificationType' => Dynamic::class,
                        'notificationId' => $notification->getId(),
                    ])
                );
            }
        }
    }
}
