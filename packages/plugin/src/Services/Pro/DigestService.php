<?php

namespace Solspace\Freeform\Services\Pro;

use Carbon\Carbon;
use craft\helpers\UrlHelper;
use craft\web\View;
use Solspace\Freeform\Bundles\Digest\Providers\DigestLoggerProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityPolicy;
use Solspace\Freeform\Library\Activity\ActivityPresentation;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Records\FeedMessageRecord;
use Solspace\Freeform\Records\FeedRecord;
use Solspace\Freeform\Records\NotificationLogRecord;
use yii\base\Component;

class DigestService extends Component
{
    public const FREQUENCY_DAILY = -1;
    public const FREQUENCY_WEEKLY_SUNDAYS = 0;
    public const FREQUENCY_WEEKLY_MONDAYS = 1;
    public const FREQUENCY_WEEKLY_TUESDAYS = 2;
    public const FREQUENCY_WEEKLY_WEDNESDAYS = 3;
    public const FREQUENCY_WEEKLY_THURSDAYS = 4;
    public const FREQUENCY_WEEKLY_FRIDAYS = 5;
    public const FREQUENCY_WEEKLY_SATURDAYS = 6;

    public const LOCK_KEY_DIGEST = 'freeform-digest-lock-key';
    public const CACHE_KEY_DIGEST = 'freeform-digest-cache-key';
    public const CACHE_TTL_DIGEST = 60 * 60 * 3; // every 3h

    public const TEMPLATE_PATH = '_templates/email/digest.twig';

    public function __construct(private DigestLoggerProvider $loggerProvider, $config = [])
    {
        parent::__construct($config);
    }

    public function triggerDigest(Carbon $refDate): void
    {
        if (!\Craft::$app->db->tableExists(FeedRecord::TABLE)) {
            return;
        }

        // Exit early if digestDate column is missing
        if (!\Craft::$app->db->getTableSchema('{{%freeform_notification_log}}')?->getColumn('digestDate')) {
            return;
        }

        if (Freeform::isLockedWithGuard(self::CACHE_KEY_DIGEST, self::LOCK_KEY_DIGEST, self::CACHE_TTL_DIGEST)) {
            return;
        }

        if (Freeform::getInstance()->edition()->isBelow(Freeform::EDITION_LITE)) {
            return;
        }

        $logger = $this->loggerProvider->getLogger();

        $logger->info('DigestService triggerDigest - Started processing');

        $freeform = Freeform::getInstance();
        $settingsService = $freeform->settings;

        $isProduction = 'production' === strtolower(\Craft::$app->getConfig()->env);
        if (!$isProduction && $settingsService->isDigestOnlyOnProduction()) {
            $logger->info('DigestService triggerDigest - Skipped - Digest only allowed on Production');
            $logger->info('DigestService triggerDigest - Finished processing');

            return;
        }

        $logger->info('DigestService triggerDigest - digest - Started processing');

        $devRecipients = $settingsService->getDigestRecipients();
        $devFrequency = $settingsService->getDigestFrequency();

        if ($devRecipients->count()) {
            $logger->debug('DigestService triggerDigest - digest - Found recipients', [
                'recipients' => $devRecipients->emailsToArray(),
                'frequency' => $devFrequency,
            ]);

            $this->parseDigest(
                NotificationLogRecord::TYPE_DIGEST_DEV,
                $devRecipients,
                $devFrequency,
                $refDate
            );
        }

        $logger->info('DigestService triggerDigest - digest - Finished processing');
        $logger->info('DigestService triggerDigest - digest-client - Started processing');

        $clientRecipients = $settingsService->getClientDigestRecipients();
        $clientFrequency = $settingsService->getClientDigestFrequency();

        if ($clientRecipients->count()) {
            $logger->debug('DigestService triggerDigest - digest-client - Found recipients', [
                'recipients' => $clientRecipients->emailsToArray(),
                'frequency' => $clientFrequency,
            ]);

            $this->parseDigest(
                NotificationLogRecord::TYPE_DIGEST_CLIENT,
                $clientRecipients,
                $clientFrequency,
                $refDate
            );
        }

        $logger->info('DigestService triggerDigest - digest-client - Finished processing');
        $logger->info('DigestService triggerDigest - Finished processing');
    }

    public function sendDigest(RecipientCollection $recipients, string $type, Carbon $rangeStart, Carbon $rangeEnd): void
    {
        $logger = $this->loggerProvider->getLogger();

        $logger->info("DigestService sendDigest - {$type} - Started processing");

        $isFullDigest = NotificationLogRecord::TYPE_DIGEST_DEV === $type;
        $mailer = Freeform::getInstance()->mailer;

        $templateMode = \Craft::$app->view->getTemplateMode();
        \Craft::$app->view->setTemplateMode(View::TEMPLATE_MODE_CP);

        $templatePath = \Craft::getAlias('@freeform/templates/'.self::TEMPLATE_PATH);
        $notification = NotificationTemplate::fromFile($templatePath);

        $logger->info("DigestService sendDigest - {$type} - Sending email", [
            'recipients' => $recipients->emailsToArray(),
        ]);

        $recipients = $mailer->processRecipients($recipients);
        $message = $mailer->compileMessage(
            $notification,
            [
                'daily' => $rangeStart->isSameDay($rangeEnd),
                'fullDigest' => $isFullDigest,
                'rangeStart' => $rangeStart,
                'rangeEnd' => $rangeEnd,
                'forms' => $this->getFormData($rangeStart, $rangeEnd),
                'errors' => $isFullDigest ? $this->getErrorData($rangeStart, $rangeEnd) : [],
                'updates' => $isFullDigest ? $this->getUpdateData() : [],
                'loggingStyle' => Freeform::getInstance()->getSettings()->getEffectiveLoggingStyle(),
                'activityRetentionDays' => max(1, min(365, Freeform::getInstance()->getSettings()->activityRetentionDays)),
            ],
            trustedTemplate: true,
        );

        $message->setTo($recipients);

        Freeform::getInstance()->get('activity')->observeEmail(static fn () => \Craft::$app->mailer->send($message), 2);
        \Craft::$app->view->setTemplateMode($templateMode);

        $logger->info("DigestService sendDigest - {$type} - Email sent");
        $logger->info("DigestService sendDigest - {$type} - Finished processing");
    }

    public function purgeNotificationLogs(): void
    {
        if (!Freeform::getInstance()->isPro()) {
            return;
        }

        $column = 'digestDate';

        // Only run if the column exists
        if (!\Craft::$app->db->getTableSchema('{{%freeform_notification_log}}')?->getColumn($column)) {
            return;
        }

        $cutoff = (new \DateTime())->modify('-8 days')->format('Y-m-d');

        NotificationLogRecord::deleteAll(['<', $column, $cutoff]);
    }

    private function parseDigest(string $type, RecipientCollection $recipients, int $frequency, Carbon $refDate): void
    {
        $logger = $this->loggerProvider->getLogger();

        $logger->info("DigestService parseDigest - {$type} - Started processing");

        if (empty($recipients->emailsToArray())) {
            $logger->info("DigestService parseDigest - {$type} - Skipped - Recipients not found");
            $logger->info("DigestService parseDigest - {$type} - Finished processing");

            return;
        }

        // Use the Craft site timezone
        $siteTimezone = new \DateTimeZone(\Craft::$app->getTimeZone());
        $refDate = $refDate->copy()->setTimezone($siteTimezone);

        // "Today" at start of day in site timezone
        $lookupStart = $refDate->clone()->startOfDay();

        $logger->info("DigestService parseDigest - {$type} - lookupStart (Site Timezone) - {$lookupStart}");

        // Frequency check:
        // - Daily (-1) -> always run
        // - Weekly (0–6) -> only run on that weekday in site timezone
        if (-1 !== $frequency && $lookupStart->dayOfWeek !== $frequency) {
            $logger->info("DigestService parseDigest - {$type} - Skipped - Frequency mismatch (dayOfWeek={$lookupStart->dayOfWeek}, expected={$frequency})");
            $logger->info("DigestService parseDigest - {$type} - Finished processing");

            return;
        }

        // Prevent duplicates: 1 digest per day per type
        $exists = NotificationLogRecord::find()
            ->where([
                'type' => $type,
                'identifier' => $type,
                'digestDate' => $lookupStart->toDateString(), // e.g. '2025-11-19'
            ])
            ->exists()
        ;

        if ($exists) {
            $logger->info("DigestService parseDigest - {$type} - Skipped - Already sent for {$lookupStart->toDateString()}");
            $logger->info("DigestService parseDigest - {$type} - Finished processing");

            return;
        }

        // Get time range in site timezone
        if (self::FREQUENCY_DAILY === $frequency) {
            // Daily: "yesterday" in site timezone
            $rangeStart = $lookupStart->copy()->subDay()->startOfDay();
            $rangeEnd = $lookupStart->copy()->subDay()->endOfDay();
        } else {
            // Weekly: previous 7 full days, ending yesterday in site timezone
            // e.g. "Weekly on Wednesdays", run Wed 19th:
            // rangeStart = Wed 12th 00:00, rangeEnd = Tue 18th 23:59:59
            $rangeStart = $lookupStart->copy()->subWeek()->startOfDay();
            $rangeEnd = $lookupStart->copy()->subDay()->endOfDay();
        }

        $logger->info("DigestService parseDigest - {$type} - Range (site timezone)", [
            'rangeStart' => $rangeStart,
            'rangeEnd' => $rangeEnd,
        ]);

        $db = \Craft::$app->getDb();
        $transaction = $db->beginTransaction();

        try {
            // Try to write log record to block duplicates
            $notificationLogRecord = new NotificationLogRecord();
            $notificationLogRecord->type = $type;
            $notificationLogRecord->identifier = $type;
            $notificationLogRecord->name = $type;
            $notificationLogRecord->digestDate = $lookupStart->toDateString(); // e.g. '2025-07-24'
            $notificationLogRecord->save(false); // skip validation

            $this->sendDigest($recipients, $type, $rangeStart, $rangeEnd);

            $transaction->commit();

            $logger->info("DigestService parseDigest - {$type} - Notification log record created");
            $logger->info("DigestService parseDigest - {$type} - Finished processing");

            return;
        } catch (\Throwable $exception) {
            $transaction->rollBack();

            if (str_contains($exception->getMessage(), 'UNIQUE') || str_contains($exception->getMessage(), 'duplicate')) {
                // Someone else already sent it
                $logger->warning("DigestService parseDigest - {$type} - Skipped - Already sent (duplicate record)");
                $logger->info("DigestService parseDigest - {$type} - Finished processing");

                return;
            }

            $logger->error("DigestService parseDigest - {$type} - Failed: {$exception->getMessage()}", ['activityRecorded' => Freeform::getInstance()->get('activity')->hasRecordedEmailFailure($exception)]);
            $logger->info("DigestService parseDigest - {$type} - Finished processing");

            // Re-throw so the queue knows it failed
            throw $exception;
        }
    }

    private function getFormData(Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $this->loggerProvider->getLogger()->info('DigestService getFormData - Range', [
            'rangeStart' => $rangeStart->toIso8601String(),
            'rangeEnd' => $rangeEnd->toIso8601String(),
        ]);

        $freeform = Freeform::getInstance();

        $formService = $freeform->forms;
        $forms = $formService->getAllForms();

        $submissions = $freeform->submissions->getSubmissionCountByForm(false, $rangeStart, $rangeEnd);
        $spam = $freeform->submissions->getSubmissionCountByForm(true, $rangeStart, $rangeEnd);

        $data = [];
        foreach ($forms as $form) {
            $data[] = [
                'form' => $form,
                'submissions' => $submissions[$form->getId()] ?? 0,
                'spam' => $spam[$form->getId()] ?? 0,
            ];
        }

        return $data;
    }

    private function getErrorData(Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $plugin = Freeform::getInstance();
        $style = $plugin->getSettings()->getEffectiveLoggingStyle();
        if ('activity' === $style) {
            return array_map(static function ($row) {
                $row = ActivityPresentation::present($row);

                return ['date' => $row['dateCreated'], 'level' => ucfirst($row['level']), 'channel' => Freeform::t(ActivityPolicy::CATEGORY_LABELS[$row['category']]), 'message' => $row['title'], 'url' => UrlHelper::cpUrl('freeform/activity', ['view' => 'events', 'eventId' => $row['id']])];
            }, $plugin->get('activity')->getOperationalEvents($rangeStart, $rangeEnd));
        }
        if ('classic' !== $style) {
            return [];
        }
        $data = [];
        foreach (['error-log' => null, 'integrations-log' => 'freeform-integrations.log', 'email-log' => 'freeform-email.log'] as $route => $file) {
            foreach ($plugin->logger->getLogReader($file) as $line) {
                if (!$line || !\in_array(strtolower($line->getLevel()), ['error', 'critical', 'alert', 'emergency', 'warning'], true)) {
                    continue;
                }
                $date = $line->getDate();
                if ($rangeStart->lte($date) && $rangeEnd->gte($date)) {
                    $data[] = ['date' => $date, 'level' => $line->getLevel(), 'channel' => $line->getChannel(), 'message' => $line->getMessage(), 'url' => UrlHelper::cpUrl('freeform/settings/'.$route)];
                    usort($data, static fn ($a, $b) => $b['date'] <=> $a['date']);
                    $data = \array_slice($data, 0, 5);
                }
            }
        }

        return $data;
    }

    private function getUpdateData(): array
    {
        $messages = FeedMessageRecord::find()
            ->where(['seen' => false])
            ->andWhere(['!=', 'type', 'new'])
            ->orderBy(['issueDate' => \SORT_DESC])
            ->all()
        ;

        $data = [];
        foreach ($messages as $message) {
            $data[] = $message->toArray();
        }

        return $data;
    }
}
