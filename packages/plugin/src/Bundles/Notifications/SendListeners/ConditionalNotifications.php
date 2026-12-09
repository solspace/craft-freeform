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
use Solspace\Freeform\Bundles\Rules\Types\NotificationRuleValidator;
use Solspace\Freeform\Events\Forms\SendDeferredConditionalNotificationsEvent;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Events\Mailer\BeforeSendEmailEvent;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;

class ConditionalNotifications extends NotificationListener
{
    public function __construct(
        private NotificationsProvider $notificationsProvider,
        private NotificationRuleValidator $ruleValidator,
        private FreeformQueueHandler $queueHandler,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SendNotificationsEvent::class, [$this, 'sendToRecipients'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SendDeferredConditionalNotificationsEvent::class, [$this, 'sendToRecipients'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeSendEmailEvent::class, [$this, 'checkRulesBeforeSend'])
        ;
    }

    public static function isProOnly(): bool
    {
        return true;
    }

    public function sendToRecipients(SendNotificationsEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $form = $event->getForm();
        if ($form->isDisabled()->conditionalNotifications) {
            return;
        }

        $notifications = $this->notificationsProvider->getByFormAndClass($form, Conditional::class);
        if (!$notifications) {
            return;
        }

        $submission = $event->getSubmission();
        $postedData = $submission->getFormFieldValues();
        $notificationIds = $event->getConditionalNotificationIds();
        $aiJob = $event->getDeferredAiFieldsJob();

        foreach ($notifications as $notification) {
            if (null !== $notificationIds && !\in_array($notification->getId(), $notificationIds, true)) {
                continue;
            }

            if ($aiJob && $this->usesAiField($notification)) {
                $aiJob->conditionalNotificationIds[] = $notification->getId();

                continue;
            }

            if (!$this->ruleValidator->isPassing($notification, $form)) {
                continue;
            }

            $recipients = $notification->getRecipients();
            $template = $notification->getTemplate();

            $prepared = $this->getProcessedRecipientsAndTemplate($event, $notification, $recipients, $template);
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
                    'notificationType' => Conditional::class,
                    'notificationId' => $notification->getId(),
                ])
            );
        }
    }

    public function checkRulesBeforeSend(BeforeSendEmailEvent $event): void
    {
        $form = $event->getForm();
        $notification = $event->getNotificationRecord();
        if (!$notification instanceof Conditional) {
            return;
        }

        $rulesPass = $this->ruleValidator->isPassing($notification, $form);
        if (!$rulesPass) {
            $event->isValid = false;
        }
    }

    private function usesAiField(Conditional $notification): bool
    {
        foreach ($notification->getRule()?->getConditions() ?? [] as $condition) {
            if ($condition->getField() instanceof AiField) {
                return true;
            }
        }

        return false;
    }
}
