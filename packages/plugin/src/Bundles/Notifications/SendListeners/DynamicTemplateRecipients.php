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

use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Components\Recipients\Recipient;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;

class DynamicTemplateRecipients extends FeatureBundle
{
    public const BAG_KEY = 'dynamicNotification';

    public function __construct(private FreeformQueueHandler $queueHandler, ?FreeformDispatcher $dispatcher = null)
    {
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

        $data = $form->getProperties()->get(self::BAG_KEY);

        $template = $data['template'] ?? null;
        $recipients = $data['recipients'] ?? [];

        if (empty($recipients)) {
            return;
        }

        $notification = $template ? $this->plugin()->notifications->getNotificationById($template) : null;
        if (!$notification) {
            $event->getMailer()->reportNotificationFailure(
                ActivityContext::MAIL_TEMPLATE_MISSING,
                $form->getId(),
                $event->getSubmission()->id,
                null,
                $event->getSiteId(),
                form: $form,
            );

            return;
        }

        $recipientCollection = new RecipientCollection();

        if (\is_array($recipients)) {
            foreach ($recipients as $recipient) {
                $recipientCollection->add(new Recipient($recipient, ''));
            }
        } else {
            $recipientCollection->add(new Recipient($recipients, ''));
        }

        $notificationTemplate = NotificationTemplate::fromRecord($notification);

        $submission = $event->getSubmission();
        $postedData = $submission->getFormFieldValues();

        $this->queueHandler->executeNotificationJob(
            new SendNotificationsJob([
                'formId' => $form->getId(),
                'submissionId' => $submission->id,
                'submissionIp' => $submission->ip,
                'siteId' => $event->getSiteId(),
                'postedData' => $postedData,
                'recipients' => $recipientCollection,
                'template' => $notificationTemplate,
                'notificationType' => 'DynamicTemplate',
            ])
        );
    }
}
