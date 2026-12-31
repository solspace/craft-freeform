<?php

namespace Solspace\Freeform\Bundles\Notifications\Export;

use Carbon\Carbon;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Facades\Markdown;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\CronExpressionHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Records\NotificationLogRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Twig\Error\Error as TwigError;
use Twig\Error\LoaderError;
use Twig\Error\SyntaxError;

class ExportNotifications extends FeatureBundle
{
    public const LOCK_KEY_EXPORT = 'export-notifications-lock-key';
    public const CACHE_KEY_EXPORT = 'export-notifications';
    public const CACHE_TTL_EXPORT = 60 * 60 * 3; // every 3h

    public const NOTIFICATION_TYPE = 'export-notification';
    private const CUSTOM_FREQUENCY = 'custom';
    private const STANDARD_FREQUENCIES = [-1, 0, 1, 2, 3, 4, 5, 6, 7];

    public function __construct(
        private NotificationLoggerProvider $notificationLoggerProvider,
    ) {
        if (app()->runningInConsole()) {
            return;
        }

        // Craft 6 implementation mirroring Response::EVENT_AFTER_SEND — run after the response is sent.
        app()->terminating([$this, 'handleNotifications']);
    }

    /**
     * Handles notifications with a standard frequency.
     *
     * @throws FreeformException
     * @throws LoaderError
     * @throws SyntaxError
     * @throws \Throwable
     */
    public function handleNotifications(): void
    {
        if (!Schema::hasTable('freeform_export_notifications')) {
            return;
        }

        if (Freeform::isLockedWithGuard(self::CACHE_KEY_EXPORT, self::LOCK_KEY_EXPORT, self::CACHE_TTL_EXPORT)) {
            return;
        }

        $logger = $this->notificationLoggerProvider->getLogger(null, null);

        $logger->info('ExportNotifications handleNotifications - Started processing');

        /** @var ExportNotificationRecord[] $notifications */
        $notifications = ExportNotificationRecord::find()
            ->where([
                'enabled' => true,
                'frequency' => self::STANDARD_FREQUENCIES,
            ])
            ->all()
        ;

        $logger->debug('ExportNotifications handleNotifications - Found notifications', [
            'count' => \count($notifications),
        ]);

        foreach ($notifications as $notification) {
            $logger->info("ExportNotifications handleNotifications - {$notification->name} - Started processing", [
                'notification' => $notification,
            ]);

            if (!$this->isExportAllowed($notification, $logger) || !$this->checkLock($notification, $logger)) {
                $logger->info("ExportNotifications handleNotifications - {$notification->name} - Finished processing", [
                    'notification' => $notification,
                ]);

                continue;
            }

            $this->sendNotification($notification, $logger, 'handleNotifications');
        }

        $logger->info('ExportNotifications handleNotifications - Finished processing');
    }

    /**
     * Handles notifications with a custom cron schedule frequency.
     *
     * @throws FreeformException
     * @throws LoaderError
     * @throws SyntaxError
     * @throws \Throwable
     */
    public function handleNotificationsWithCustomCronSchedule(): void
    {
        if (!Schema::hasTable('freeform_export_notifications')) {
            return;
        }

        $logger = $this->notificationLoggerProvider->getLogger(null, null);

        /** @var ExportNotificationRecord[] $notifications */
        $notifications = ExportNotificationRecord::find()
            ->where([
                'enabled' => true,
                'frequency' => self::CUSTOM_FREQUENCY,
            ])
            ->all()
        ;

        foreach ($notifications as $notification) {
            if (!$this->isExportAllowed($notification, $logger) || !$this->checkLockWithCustomCronSchedule($notification, $logger)) {
                continue;
            }

            $logger->info("ExportNotifications handleNotificationsWithCustomCronSchedule - {$notification->name} - Started processing");

            $this->sendNotification($notification, $logger, 'handleNotificationsWithCustomCronSchedule');

            $logger->info("ExportNotifications handleNotificationsWithCustomCronSchedule - {$notification->name} - Finished processing");
        }
    }

    private function isExportAllowed(ExportNotificationRecord $notification, LoggerInterface $logger): bool
    {
        $profile = $notification->getProfile();
        if ($profile && Freeform::getInstance()->exportProfiles->isExportTypeAllowed($profile, (string) $notification->fileType)) {
            return true;
        }

        $logger->warning('Export notification skipped because its profile or allowed file type is unavailable.', [
            'notificationId' => $notification->id,
            'profileId' => $notification->profileId,
            'fileType' => $notification->fileType,
        ]);

        return false;
    }

    private function sendNotification(ExportNotificationRecord $notification, LoggerInterface $logger, string $logMethod): void
    {
        $freeform = Freeform::getInstance();
        $mailer = $freeform->mailer;
        $exportService = $freeform->exportProfiles;

        $profile = $notification->getProfile();
        $form = $profile->getForm();
        if (!$form) {
            return;
        }

        $render = $freeform->exportNotifications->getTemplateRenderer($notification, $profile, $form);
        $markdown = ExportNotificationRecord::FORMAT_MARKDOWN === $notification->getMessageFormat();

        try {
            $subject = $render($notification->subject);
            $html = $render($notification->message, true);
            $text = $render($notification->message);
            $fileName = $render($notification->fileName);
        } catch (TwigError) {
            $logger->warning('Review the Twig in this export notification before sending it.', ['notificationId' => $notification->id]);

            return;
        }

        $record = NotificationTemplateRecord::create();
        $record->id = 0;
        $record->uid = StringHelper::UUID();
        $record->name = 'Export Notification';
        $record->handle = 'export-notification';
        $record->fromName = ProjectConfig::get('email.fromName');
        $record->fromEmail = ProjectConfig::get('email.fromEmail');
        $record->subject = '';
        $record->bodyHtml = '';
        $record->bodyText = '';

        $template = NotificationTemplate::fromRecord($record);
        $recipients = RecipientCollection::fromArray(json_decode($notification->recipients), isTemplate: true);
        $processedRecipients = $mailer->processRecipients($recipients, $form);

        $recipientLogContext = [
            'recipients' => $recipients->emailsToArray(),
            'processedRecipients' => $processedRecipients,
        ];

        if (!app()->runningInConsole()) {
            $recipientLogContext += [
                'notification' => $notification,
                'form' => $form,
                'profile' => $profile,
                'template' => $template,
            ];
        }

        $logger->debug("ExportNotifications {$logMethod} - {$notification->name} - Found recipients", $recipientLogContext);

        $message = $mailer->compileMessage($template, ['form' => $form, 'profile' => $profile, 'date' => new Carbon()], $logger);
        $message
            ->setSubject(htmlspecialchars_decode($subject, \ENT_QUOTES))
            ->setTextBody($text)
            ->setHtmlBody($markdown ? Markdown::parse($html, 'gfm-comment') : $html)
            ->setTo($processedRecipients)
        ;

        $exporter = $exportService->createProfileExporter($notification->fileType, $profile);

        $exportFile = tmpfile();
        if (false === $exportFile) {
            throw new \RuntimeException('Could not create a temporary export file.');
        }

        try {
            $exporter->export($exportFile);

            $message->attach(
                stream_get_meta_data($exportFile)['uri'],
                [
                    'fileName' => $fileName.'.'.$exporter->getFileExtension(),
                    'contentType' => $exporter->getMimeType(),
                ]
            );

            $emailLogContext = [
                'recipients' => $recipients->emailsToArray(),
                'processedRecipients' => $processedRecipients,
            ];

            if (!app()->runningInConsole()) {
                $emailLogContext['message'] = $message;
            }

            $logger->info("ExportNotifications {$logMethod} - {$notification->name} - Sending email", $emailLogContext);

            $freeform->activity->observeEmail(static fn () => $message->send(), 3);
        } finally {
            fclose($exportFile);
        }

        $logger->info("ExportNotifications {$logMethod} - {$notification->name} - Email sent");
        $logger->info("ExportNotifications {$logMethod} - {$notification->name} - Finished processing");
    }

    /**
     * @throws \DateInvalidTimeZoneException
     * @throws \Throwable
     */
    private function checkLock(ExportNotificationRecord $record, LoggerInterface $logger): bool
    {
        $logger->info("ExportNotifications checkLock - {$record->name} - Started processing");

        if (empty($record->getRecipientArray())) {
            $logger->info("ExportNotifications checkLock - {$record->name} - Skipped - Recipients not found");
            $logger->info("ExportNotifications checkLock - {$record->name} - Finished processing");

            return false;
        }

        $frequency = (int) $record->frequency;
        if (7 === $frequency) {
            $frequency = 0; // Older export notification forms saved Sunday as 7.
        }
        $type = self::NOTIFICATION_TYPE;

        // Use the Craft site timezone
        $siteTimezone = new \DateTimeZone(Cms::timezone());

        // "Today" at start of day in site timezone
        $lookupStart = (new Carbon('now'))->setTimezone($siteTimezone)->startOfDay();

        $logger->info("ExportNotifications checkLock - {$record->name} - lookupStart (Site Timezone) - {$lookupStart}");

        // Frequency check:
        // - Daily (-1) -> always run
        // - Weekly (0–6) -> only run on that weekday in site timezone
        if (-1 !== $frequency && $lookupStart->dayOfWeek !== $frequency) {
            $logger->info("ExportNotifications checkLock - {$record->name} - Skipped - Frequency mismatch (dayOfWeek={$lookupStart->dayOfWeek}, expected={$frequency})");
            $logger->info("ExportNotifications checkLock - {$record->name} - Finished processing");

            return false;
        }

        return $this->createNotificationLog(
            $record,
            $logger,
            $type,
            (string) $record->id,
            $lookupStart->toDateString(),
            $lookupStart->toDateString(),
            'checkLock'
        );
    }

    /**
     * @throws \DateInvalidTimeZoneException
     * @throws \Throwable
     */
    private function checkLockWithCustomCronSchedule(ExportNotificationRecord $record, LoggerInterface $logger): bool
    {
        if (empty($record->getRecipientArray())) {
            return false;
        }

        $type = self::NOTIFICATION_TYPE;

        // Use the Craft site timezone
        $siteTimezone = new \DateTimeZone(Cms::timezone());

        $now = (new Carbon('now'))->setTimezone($siteTimezone);
        $digestDate = $now->copy()->startOfDay()->toDateString();
        $identifier = $record->id.':'.$now->format('YmdHi');

        if (!CronExpressionHelper::isDue($record->cronExpression, $now)) {
            return false;
        }

        $logger->info("ExportNotifications checkLockWithCustomCronSchedule - {$record->name} - Started processing");
        $logger->info("ExportNotifications checkLockWithCustomCronSchedule - {$record->name} - now (Site Timezone) - {$now}");

        return $this->createNotificationLog(
            $record,
            $logger,
            $type,
            $identifier,
            $digestDate,
            $now->format('Y-m-d H:i'),
            'checkLockWithCustomCronSchedule'
        );
    }

    private function createNotificationLog(
        ExportNotificationRecord $record,
        LoggerInterface $logger,
        string $type,
        string $identifier,
        string $digestDate,
        string $sentFor,
        string $logMethod,
    ): bool {
        $exists = NotificationLogRecord::find()
            ->where([
                'type' => $type,
                'identifier' => $identifier,
                'digestDate' => $digestDate,
            ])
            ->exists()
        ;

        if ($exists) {
            $logger->info("ExportNotifications {$logMethod} - {$record->name} - Skipped - Already sent for {$sentFor}");
            $logger->info("ExportNotifications {$logMethod} - {$record->name} - Finished processing");

            return false;
        }

        try {
            DB::transaction(static function () use ($type, $identifier, $record, $digestDate): void {
                // Try to write log record to block duplicates
                $notificationLogRecord = new NotificationLogRecord();
                $notificationLogRecord->type = $type;
                $notificationLogRecord->identifier = $identifier;
                $notificationLogRecord->name = $record->name;
                $notificationLogRecord->digestDate = $digestDate;
                $notificationLogRecord->save(false); // skip validation
            });

            $logger->info("ExportNotifications {$logMethod} - {$record->name} - Notification log record created");
            $logger->info("ExportNotifications {$logMethod} - {$record->name} - Finished processing");

            return true;
        } catch (\Throwable $exception) {
            if (str_contains($exception->getMessage(), 'UNIQUE') || str_contains($exception->getMessage(), 'Duplicate')) {
                $logger->warning("ExportNotifications {$logMethod} - {$record->name} - Skipped - Already sent (duplicate record)");
                $logger->info("ExportNotifications {$logMethod} - {$record->name} - Finished processing");

                return false;
            }

            $logger->error("ExportNotifications {$logMethod} - {$record->name} - Failed: {$exception->getMessage()}", ['activityRecorded' => Freeform::getInstance()->activity->hasRecordedEmailFailure($exception)]);
            $logger->info("ExportNotifications {$logMethod} - {$record->name} - Finished processing");

            // Re-throw so the queue knows it failed
            throw $exception;
        }
    }
}
