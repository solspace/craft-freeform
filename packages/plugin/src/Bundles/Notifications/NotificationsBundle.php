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

namespace Solspace\Freeform\Bundles\Notifications;

use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Events\Notifications\RegisterNotificationTypesEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Notifications\Types\Dynamic\Dynamic;
use Solspace\Freeform\Notifications\Types\EmailField\EmailField;

class NotificationsBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessSubmissionEvent::class, [$this, 'sendNotifications'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterNotificationTypesEvent::class, [$this, 'registerNotificationTypes'])
        ;
    }

    public function sendNotifications(ProcessSubmissionEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $form = $event->getForm();
        $submission = $event->getSubmission();

        if ($form->isMarkedAsSpam()) {
            return;
        }

        $siteId = $this->getNotificationSiteId($form, $submission);

        app(FreeformDispatcher::class)->dispatch(
            new SendNotificationsEvent($form, $submission, $this->plugin()->mailer, $siteId, $event->getDeferredAiFieldsJob())
        );
    }

    public function registerNotificationTypes(RegisterNotificationTypesEvent $event): void
    {
        $event->addType(Admin::class);
        $event->addType(EmailField::class);
        $event->addType(Dynamic::class);
        $event->addType(Conditional::class);
    }

    private function getNotificationSiteId(Form $form, Submission $submission): int
    {
        if ($submission->siteId) {
            return $submission->siteId;
        }

        if ($form->getSiteId()) {
            return $form->getSiteId();
        }

        return Sites::getCurrentSite()->id;
    }
}
