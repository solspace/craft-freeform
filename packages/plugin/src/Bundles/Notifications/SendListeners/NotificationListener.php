<?php

namespace Solspace\Freeform\Bundles\Notifications\SendListeners;

use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Events\Notifications\PrepareNotificationEvent;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;

class NotificationListener extends FeatureBundle
{
    /**
     * @return null|array{RecipientCollection, NotificationTemplate}
     */
    protected function getProcessedRecipientsAndTemplate(
        SendNotificationsEvent $event,
        NotificationInterface $notification,
        ?RecipientCollection $recipientCollection,
        ?NotificationTemplate $notificationTemplate,
        bool $reportMissingRecipients = true,
    ): ?array {
        $form = $event->getForm();
        $submission = $event->getSubmission();
        $hadRecipients = $recipientCollection?->count() > 0;

        try {
            $prepareEvent = app(FreeformDispatcher::class)->dispatch(
                new PrepareNotificationEvent($form, $notification, $recipientCollection, $notificationTemplate),
            );
        } catch (\Throwable $exception) {
            $event->getMailer()->reportNotificationFailure(
                ActivityContext::MAIL_PREPARATION_FAILED,
                $form->getId(),
                $submission->id,
                $notification->getId(),
                $event->getSiteId(),
                exception: $exception,
                form: $form,
            );

            return null;
        }

        $template = $prepareEvent->getTemplate();
        $recipients = $prepareEvent->getRecipients();
        if ($template && $recipients->count()) {
            return [$recipients, $template];
        }

        // A preparation handler can intentionally suppress an otherwise valid send.
        $missingRecipients = !$recipients->count();
        if ($missingRecipients ? $reportMissingRecipients && !$hadRecipients : !$notificationTemplate) {
            $event->getMailer()->reportNotificationFailure(
                $missingRecipients ? ActivityContext::MAIL_NO_RECIPIENTS : ActivityContext::MAIL_TEMPLATE_MISSING,
                $form->getId(),
                $submission->id,
                $notification->getId(),
                $event->getSiteId(),
                form: $form,
            );
        }

        return null;
    }
}
