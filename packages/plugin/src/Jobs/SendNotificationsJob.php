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

namespace Solspace\Freeform\Jobs;

use craft\helpers\StringHelper;
use craft\queue\BaseJob;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Integrations\ProcessPostedValuesEvent;
use Solspace\Freeform\Events\Notifications\PrepareSendNotificationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Mailing\RetryableNotificationPreparationException;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use yii\base\Event;
use yii\queue\RetryableJobInterface;

class SendNotificationsJob extends BaseJob implements NotificationJobInterface, RetryableJobInterface
{
    public const EVENT_PREPARE_NOTIFICATION_JOB = 'prepare-send-notification';

    public ?int $formId = null;
    public ?int $submissionId = null;
    public array $postedData = [];
    public ?RecipientCollection $recipients = null;
    public ?NotificationTemplate $template = null;
    public ?int $siteId = null;
    public array $headers = [];
    public ?string $notificationType;
    public ?int $notificationId = null;
    public ?string $submissionIp = null;

    public function __construct($config = [])
    {
        parent::__construct($config);

        Event::trigger(
            $this,
            self::EVENT_PREPARE_NOTIFICATION_JOB,
            new PrepareSendNotificationEvent($this)
        );

        if (!$this->siteId) {
            $this->siteId = \Craft::$app->getSites()->getCurrentSite()->id;
        }
    }

    public function execute($queue): void
    {
        $freeform = Freeform::getInstance();
        $notificationProvider = \Craft::$container->get(NotificationsProvider::class);

        $sites = \Craft::$app->getSites();
        $originalSiteId = $sites->getCurrentSite()->id;
        $originalLanguage = \Craft::$app->language;
        $site = null === $this->siteId ? $sites->getPrimarySite() : $sites->getSiteById($this->siteId, false);
        if (!$site) {
            $freeform->mailer->reportNotificationFailure(
                ActivityContext::MAIL_FORM_RESOLUTION_FAILED,
                $this->formId,
                $this->submissionId,
                $this->notificationId,
                $this->siteId,
            );

            return;
        }

        try {
            $sites->setCurrentSite($site);
            \Craft::$app->language = $site->language;

            // Load translated field labels in the notification's site context.
            $form = $freeform->forms->getFormById($this->formId, $site->handle);
            if (!$form) {
                // The form is not mapped to the submission's site (e.g. a site added after the form was created),
                // so fall back to the site-less form, the same way Submission::getForm() does.
                $form = $freeform->forms->getFormById($this->formId);
            }

            if (!$form) {
                $freeform->mailer->reportNotificationFailure(
                    ActivityContext::MAIL_FORM_RESOLUTION_FAILED,
                    $this->formId,
                    $this->submissionId,
                    $this->notificationId,
                    $this->siteId,
                );

                return;
            }

            $notification = $this->notificationId
                ? $notificationProvider->getByFormAndId($form, $this->notificationId)
                : null;
            $logger = $this->getLogger($notification, $form);

            if (!$this->recipients || !$this->template) {
                $freeform->mailer->reportNotificationFailure(
                    !$this->recipients ? ActivityContext::MAIL_NO_RECIPIENTS : ActivityContext::MAIL_TEMPLATE_MISSING,
                    $form->getId(),
                    $this->submissionId,
                    $this->notificationId,
                    $this->siteId,
                    $logger,
                    form: $form,
                );

                return;
            }

            if ($this->submissionId) {
                $submission = Submission::find()
                    ->id($this->submissionId)
                    ->siteId($this->siteId)
                    ->isHidden(null)
                    ->one()
                ;
            } else {
                $submission = $this->createTmpSubmission($form);
            }

            if (!$submission) {
                $logger->warning('Stored submission could not be loaded for the notification job; using posted data instead.', [
                    'form' => $form->getHandle(),
                    'submissionId' => $this->submissionId,
                    'siteId' => $this->siteId,
                ]);

                $submission = $this->createTmpSubmission($form);
            }

            if ($submission && $submission->isSpam) {
                return;
            }

            $event = new ProcessPostedValuesEvent($form, $submission, $this->postedData);
            Event::trigger(FormJobInterface::class, FormJobInterface::EVENT_PROCESS_POSTED_DATA, $event);

            $form->valuesFromSubmission($event->getSubmission());

            if (!$this->template->usesRestrictedTwig() && is_numeric($this->template->id ?? null)
                && !NotificationTemplateRecord::find()->where([
                    'id' => (int) $this->template->id,
                    'formId' => null,
                    AdvancedTwig::ATTRIBUTE => true,
                ])->exists()) {
                $this->template->restrictTwig();
            }

            $freeform->mailer->sendEmailForJob(
                $form,
                $this->recipients,
                $this->template,
                $submission,
                $this->headers,
                $logger,
                $notification,
            );
        } catch (RetryableNotificationPreparationException $exception) {
            // Start the queue's trace here, outside of the mailer call with submission arguments.
            throw new RetryableNotificationPreparationException($exception->getMessage(), $exception->getCode());
        } finally {
            // Stop leaking the notification site into the next job
            $sites->setCurrentSite($originalSiteId);

            \Craft::$app->language = $originalLanguage;
        }
    }

    public function getTtr(): int
    {
        return (int) \Craft::$app->getQueue()->ttr;
    }

    public function canRetry($attempt, $error): bool
    {
        $attempts = (int) \Craft::$app->getQueue()->attempts;
        if ($error instanceof RetryableNotificationPreparationException) {
            $attempts = max(2, $attempts);
        }

        return $attempt < $attempts;
    }

    protected function defaultDescription(): ?string
    {
        return Freeform::t('Freeform: Processing Notifications');
    }

    private function getLogger(?NotificationInterface $notification, Form $form): LoggerInterface
    {
        $loggerProvider = \Craft::$container->get(NotificationLoggerProvider::class);

        return $loggerProvider->getLogger($notification, $form);
    }

    private function createTmpSubmission(Form $form): Submission
    {
        $submission = Submission::create($form);
        $submission->setFormFieldValues($this->postedData);

        $submission->id = 0;
        $submission->incrementalId = 0;
        $submission->uid = StringHelper::UUID();
        $submission->siteId = $this->siteId;
        $submission->ip = $this->submissionIp;
        $submission->statusId = $form->getSettings()->getGeneral()->defaultStatus;
        $submission->dateCreated = new \DateTime();
        $submission->title = Submission::generateTitle($submission, $form);

        $form->setSubmission($submission);

        return $submission;
    }
}
