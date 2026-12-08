<?php

namespace Solspace\Freeform\Services;

use craft\db\Query;
use craft\elements\User;
use craft\helpers\App;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Fields\Interfaces\EncryptionInterface;
use Solspace\Freeform\Fields\Interfaces\NoEmailPresenceInterface;
use Solspace\Freeform\Fields\Interfaces\NoRenderInterface;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Fields\Interfaces\OptionsInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Submissions\ReplyMessageDefaults;
use Solspace\Freeform\Library\Submissions\ReplyNameShortcuts;
use Solspace\Freeform\Library\Submissions\ReplyValidationException;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\SubmissionReplyRecord;
use yii\db\IntegrityException;
use yii\mail\MailEvent;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;

class SubmissionReplyService
{
    public function __construct(private ?Settings $settings = null) {}

    public function canView(Submission $submission): bool
    {
        return Freeform::getInstance()->isPro()
            && $submission->id
            && !$submission->isSpam
            && !$submission->isHidden
            && !$submission->trashed
            && PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS)
            && $submission->getIsEditable()
            && \in_array($submission->siteId, \Craft::$app->getSites()->getEditableSiteIds(), true);
    }

    public function canSend(): bool
    {
        return $this->isEnabled() && PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_REPLY);
    }

    public function expectsReplies(): bool
    {
        return $this->isEnabled() && \in_array($this->getSettings()->emailResponseWorkflow, [
            Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED,
            Settings::EMAIL_RESPONSE_WORKFLOW_TRACK_UNTIL_REPLIED,
        ], true);
    }

    public function allowsReplyDismissal(): bool
    {
        return $this->isEnabled() && Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED === $this->getSettings()->emailResponseWorkflow;
    }

    public function isReplyDismissed(Submission $submission): bool
    {
        return $submission->replyDismissed && $this->allowsReplyDismissal();
    }

    public function getReplyState(Submission $submission, bool $hasSentReply): string
    {
        if ($hasSentReply || $submission->hasPurgedReplies) {
            return 'replied';
        }

        return $this->isReplyDismissed($submission) ? 'dismissed' : 'pending';
    }

    public function setReplyNeeded(Submission $submission, bool $needed): void
    {
        \Craft::$app->getDb()->createCommand()
            ->update(Submission::TABLE, ['replyDismissed' => !$needed], ['id' => $submission->id])
            ->execute()
        ;
        $submission->replyDismissed = !$needed;
    }

    /** @return array{subject: string, greeting: string, signature: string} */
    public function getMessageDefaults(array $insertableValues, string $submissionTitle): array
    {
        $settings = $this->getSettings();

        return [
            'subject' => ReplyMessageDefaults::prepareSubject($settings->emailResponseSubject, $submissionTitle),
            ...ReplyMessageDefaults::prepare($settings->emailResponseGreeting, $settings->emailResponseSignature, $insertableValues),
        ];
    }

    /** @return array{name: string, email: string} */
    public function getSender(Submission $submission): array
    {
        try {
            $mailer = \Craft::$app->getMailer();
            $from = $mailer->from;
            $siteOverrides = $mailer->siteOverrides;
        } catch (\Throwable) {
            $settings = App::mailSettings();
            $from = [$settings->fromEmail => $settings->fromName];
            $siteOverrides = $settings->siteOverrides;
        }

        $sender = \is_array($from) ? reset($from) : $from;
        if ($sender instanceof User) {
            $email = $sender->email;
            $name = $sender->getFriendlyName();
        } elseif (\is_array($from) && \is_string($key = array_key_first($from))) {
            $email = $key;
            $name = $sender;
        } else {
            $email = $sender;
            $name = null;
        }

        $override = $siteOverrides[$submission->getSite()->uid] ?? [];

        return [
            'name' => (string) App::parseEnv($override['fromName'] ?? $name),
            'email' => (string) App::parseEnv($override['fromEmail'] ?? $email),
        ];
    }

    /** @return array<string, string[]> Email addresses and their field labels. */
    public function getRecipients(Submission $submission): array
    {
        $recipients = [];
        foreach ($submission->getFieldCollection() as $field) {
            if (!$field instanceof EmailField) {
                continue;
            }

            $value = $field->getValue();
            if (!\is_string($value)) {
                continue;
            }

            $email = trim($value);
            if (filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                $recipients[$email][] = $field->getLabel();
            }
        }

        return $recipients;
    }

    /** @return array<array{handle: string, label: string, value: string, shortcut?: bool}> */
    public function getInsertableValues(Submission $submission): array
    {
        $values = [];
        foreach ($submission->getFieldCollection() as $field) {
            $handle = $field->getHandle();
            if (!$handle || $field instanceof NoEmailPresenceInterface || $field instanceof NoRenderInterface
                || $field instanceof NoStorageInterface || $field instanceof TableField
                || ($field instanceof EncryptionInterface && $field->isEncrypted())) {
                continue;
            }

            $value = trim($field instanceof OptionsInterface ? $field->getLabelsAsString() : $field->getValueAsString());
            if ('' !== $value) {
                $values[] = ['handle' => $handle, 'label' => $field->getLabel(), 'value' => $value];
            }
        }

        return ReplyNameShortcuts::prependTo($values);
    }

    /** @return SubmissionReplyRecord[] */
    public function getHistory(int $submissionId): array
    {
        return SubmissionReplyRecord::find()->where(['submissionId' => $submissionId])->orderBy(['id' => \SORT_DESC])->all();
    }

    public function getLatestSent(int $submissionId): ?SubmissionReplyRecord
    {
        return SubmissionReplyRecord::sentReplies()->andWhere(['reply.submissionId' => $submissionId])->one();
    }

    public function purgeExpiredReplies(): void
    {
        $days = $this->getSettings()->getEmailReplyRetentionDays();
        if (!$days || !Freeform::getInstance()->isPro()) {
            return;
        }

        // Limit each queue run so large backlogs can be cleared over several jobs.
        $this->purgeReplies($days, maxBatches: 20);
    }

    public function countSentReplies(?int $formId): int
    {
        return (int) $this->getSentRepliesQuery($formId)->count();
    }

    public function purgeReplies(?int $days, ?int $formId = null, ?int $maxBatches = null): int
    {
        $query = $this->getSentRepliesQuery($formId);
        if (null !== $days) {
            $cutoff = new \DateTimeImmutable("-{$days} days", new \DateTimeZone('UTC'));
            $query->andWhere(['<=', 'sentAt', $cutoff->format('Y-m-d H:i:s')]);
        }

        $db = \Craft::$app->getDb();
        $table = SubmissionReplyRecord::tableName();
        $query->select(['id', 'submissionId'])->orderBy(['sentAt' => \SORT_ASC, 'id' => \SORT_ASC])->limit(500);
        $total = 0;

        for ($batch = 0; null === $maxBatches || $batch < $maxBatches; ++$batch) {
            $deleted = $db->transaction(static function () use ($db, $table, $query): int {
                $rows = $query->all($db);
                if (!$rows) {
                    return 0;
                }

                $db->createCommand()->update(
                    Submission::TABLE,
                    ['hasPurgedReplies' => true],
                    ['id' => array_unique(array_column($rows, 'submissionId')), 'hasPurgedReplies' => false],
                )->execute();

                return $db->createCommand()->delete(
                    $table,
                    ['and', $query->where, ['id' => array_column($rows, 'id')]],
                )->execute();
            });
            $total += $deleted;

            if ($deleted < 500) {
                break;
            }
        }

        return $total;
    }

    /**
     * @param SubmissionReplyRecord[] $history
     *
     * @return array{sentCount: int, firstSentDate: ?\DateTimeImmutable}
     */
    public function getResponseSummary(array $history): array
    {
        $sentCount = 0;
        $firstSentDate = null;
        foreach ($history as $reply) {
            if (SubmissionReplyRecord::SENT !== $reply->status || !($sentDate = $reply->getSentDate())) {
                continue;
            }

            ++$sentCount;
            if (null === $firstSentDate || $sentDate < $firstSentDate) {
                $firstSentDate = $sentDate;
            }
        }

        return ['sentCount' => $sentCount, 'firstSentDate' => $firstSentDate];
    }

    /**
     * @param SubmissionReplyRecord[] $replies
     *
     * @return array<int, string>
     */
    public function getSenderProfileUrls(array $replies): array
    {
        $urls = [];
        $urlsByUserId = [];
        foreach ($replies as $reply) {
            if (SubmissionReplyRecord::SENT !== $reply->status || !$reply->sentAt) {
                continue;
            }

            $userId = $reply->sentByUserId;
            if ($userId && \array_key_exists($userId, $urlsByUserId)) {
                $url = $urlsByUserId[$userId];
            } else {
                $url = $this->getSenderProfileUrl($reply);
                if ($userId) {
                    $urlsByUserId[$userId] = $url;
                }
            }

            if ($url) {
                $urls[$reply->id] = $url;
            }
        }

        return $urls;
    }

    public function getSenderProfileUrl(?SubmissionReplyRecord $reply): ?string
    {
        $viewer = \Craft::$app->getUser()->getIdentity();
        if (!$reply || SubmissionReplyRecord::SENT !== $reply->status || !$reply->getSentDate() || !$viewer) {
            return null;
        }

        if ($reply->sentByUserId) {
            $sender = \Craft::$app->getUsers()->getUserById($reply->sentByUserId);
        } else {
            // Older replies stored only a name. Match a login name that existed at the time.
            $sender = User::find()->status(null)->andWhere(['users.username' => $reply->sentByName])->one();
            if (!$sender || $sender->username !== $reply->sentByName
                || $sender->getFriendlyName() !== $reply->sentByName
                || !$sender->dateCreated || $sender->dateCreated > $reply->getSentDate()) {
                return null;
            }
        }

        return $sender?->canView($viewer) ? $sender->getCpEditUrl() : null;
    }

    public function send(
        Submission $submission,
        string $authorName,
        string $requestKey,
        string $recipient,
        string $subject,
        #[\SensitiveParameter]
        string $body,
        #[\SensitiveParameter]
        string $cc = '',
        #[\SensitiveParameter]
        string $bcc = '',
        ?int $senderId = null,
    ): SubmissionReplyRecord {
        if (!preg_match('/\A[0-9a-f]{32}\z/', $requestKey)) {
            throw new BadRequestHttpException(Freeform::t('Reload the submission before sending a reply.'));
        }

        $key = ['submissionId' => $submission->id, 'requestKey' => $requestKey];
        $existing = SubmissionReplyRecord::findOne($key);
        if ($existing) {
            return $existing;
        }

        $this->requireRecipient($submission, $recipient);
        $ccAddresses = $this->parseCopyAddresses($cc, 'cc');
        $bccAddresses = $this->parseCopyAddresses($bcc, 'bcc');
        $to = strtolower($recipient);
        if (isset($ccAddresses[$to])) {
            throw new ReplyValidationException('cc', Freeform::t('This address is already in To.'));
        }
        if (isset($bccAddresses[$to]) || array_intersect_key($ccAddresses, $bccAddresses)) {
            throw new ReplyValidationException('bcc', Freeform::t('Use each email address only once.'));
        }

        $subject = trim($subject);
        if ('' === $subject) {
            throw new ReplyValidationException('subject', Freeform::t('Enter a subject.'));
        }
        if (mb_strlen($subject) > 255) {
            throw new ReplyValidationException('subject', Freeform::t('Your subject is too long.'));
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $subject)) {
            throw new ReplyValidationException('subject', Freeform::t('Use a single line for the subject.'));
        }
        if ('' === trim($body)) {
            throw new ReplyValidationException('body', Freeform::t('Enter a message.'));
        }
        if (mb_strlen($body) > 10000 || str_contains($body, "\0")) {
            throw new ReplyValidationException('body', Freeform::t('Shorten the message or remove unsupported characters.'));
        }

        $reply = new SubmissionReplyRecord($key + [
            'authorName' => mb_substr($authorName, 0, 255),
            'recipient' => $recipient,
            'cc' => $ccAddresses ? json_encode(array_values($ccAddresses), \JSON_THROW_ON_ERROR) : null,
            'bcc' => $bccAddresses ? json_encode(array_values($bccAddresses), \JSON_THROW_ON_ERROR) : null,
            'subject' => $subject,
            'body' => $body,
            'status' => SubmissionReplyRecord::SENDING,
            'attempt' => 1,
        ]);

        try {
            if (!$reply->insert(false)) {
                throw new \RuntimeException('Unable to save the submission reply.');
            }
        } catch (IntegrityException $exception) {
            // A concurrent request may have inserted the same key after our lookup.
            return SubmissionReplyRecord::findOne($key) ?? throw $exception;
        }

        return $this->deliver($submission, $reply, $authorName, $senderId);
    }

    public function retry(Submission $submission, int $replyId, int $attempt, string $senderName, ?int $senderId = null): SubmissionReplyRecord
    {
        $reply = SubmissionReplyRecord::findOne(['id' => $replyId, 'submissionId' => $submission->id]);
        if (!$reply) {
            throw new NotFoundHttpException();
        }
        if (SubmissionReplyRecord::FAILED !== $reply->status || $attempt !== (int) $reply->attempt) {
            return $reply;
        }

        $this->requireRecipient($submission, $reply->recipient);
        $claimed = SubmissionReplyRecord::updateAll(
            ['status' => SubmissionReplyRecord::SENDING, 'attempt' => $attempt + 1, 'dateUpdated' => gmdate('Y-m-d H:i:s')],
            ['id' => $replyId, 'status' => SubmissionReplyRecord::FAILED, 'attempt' => $attempt],
        );
        $reply->refresh();

        return $claimed ? $this->deliver($submission, $reply, $senderName, $senderId) : $reply;
    }

    private function getSentRepliesQuery(?int $formId): Query
    {
        $query = (new Query())->from(SubmissionReplyRecord::tableName())->where(['status' => SubmissionReplyRecord::SENT]);
        if (null !== $formId) {
            $submissions = (new Query())->select('id')->from(Submission::TABLE)->where(['formId' => $formId]);
            $query->andWhere(['submissionId' => $submissions]);
        }

        return $query;
    }

    private function isEnabled(): bool
    {
        return Freeform::getInstance()->isPro() && $this->getSettings()->allowEmailResponses;
    }

    private function getSettings(): Settings
    {
        return $this->settings ?? Freeform::getInstance()->getSettings();
    }

    private function requireRecipient(Submission $submission, string $recipient): void
    {
        if ('' === $recipient) {
            throw new ReplyValidationException('recipient', Freeform::t('Choose an email address.'));
        }
        if (!isset($this->getRecipients($submission)[$recipient])) {
            throw new ReplyValidationException('recipient', Freeform::t('Choose an email address saved on this submission.'));
        }
    }

    /** @return array<string, string> */
    private function parseCopyAddresses(#[\SensitiveParameter] string $value, string $field): array
    {
        if (\strlen($value) > 4096) {
            throw new ReplyValidationException($field, Freeform::t('This list of addresses is too long.'));
        }

        $addresses = [];
        foreach (preg_split('/[,;]/', $value) as $address) {
            $address = trim($address);
            if ('' === $address) {
                continue;
            }
            if (!filter_var($address, \FILTER_VALIDATE_EMAIL)) {
                throw new ReplyValidationException($field, Freeform::t('Enter valid email addresses separated by commas.'));
            }

            $addresses[strtolower($address)] ??= $address;
        }

        return $addresses;
    }

    private function deliver(Submission $submission, SubmissionReplyRecord $reply, string $senderName, ?int $senderId): SubmissionReplyRecord
    {
        $status = $this->deliverMessage($submission, $reply);
        $now = gmdate('Y-m-d H:i:s');
        $attributes = ['status' => $status, 'dateUpdated' => $now];
        if (SubmissionReplyRecord::SENT === $status) {
            $attributes['sentByName'] = mb_substr($senderName, 0, 255);
            $attributes['sentByUserId'] = $senderId;
            $attributes['sentAt'] = $now;
        }
        $reply->updateAttributes($attributes);

        return $reply;
    }

    private function deliverMessage(Submission $submission, SubmissionReplyRecord $reply): string
    {
        try {
            $mailer = \Craft::$app->getMailer();
            $message = $mailer->compose()
                ->setTo($reply->recipient)
                ->setCc($reply->getCcAddresses())
                ->setBcc($reply->getBccAddresses())
                ->setSubject($reply->subject)
                ->setTextBody($reply->body)
            ;
            $message->siteId = $submission->siteId;
        } catch (\Throwable) {
            \Craft::warning('Unable to prepare a submission reply email.', __METHOD__);

            return SubmissionReplyRecord::FAILED;
        }

        $beforeSend = $afterSend = null;
        $before = static function (MailEvent $event) use ($message, &$beforeSend): void {
            if ($event->message === $message) {
                $beforeSend = $event;
            }
        };
        $after = static function (MailEvent $event) use ($message, &$afterSend): void {
            if ($event->message === $message) {
                $afterSend = $event;
            }
        };
        $mailer->on($mailer::EVENT_BEFORE_SEND, $before);
        $mailer->on($mailer::EVENT_AFTER_SEND, $after);

        try {
            $sent = $mailer->send($message);
        } catch (\Throwable) {
            \Craft::warning('Unable to confirm delivery of a submission reply email.', __METHOD__);
            $sent = false;
        } finally {
            $mailer->off($mailer::EVENT_BEFORE_SEND, $before);
            $mailer->off($mailer::EVENT_AFTER_SEND, $after);
        }

        if ($sent || $afterSend?->isSuccessful) {
            return $mailer->useFileTransport || \Craft::$app->getConfig()->getGeneral()->getTestToEmailAddress()
                ? SubmissionReplyRecord::TEST
                : SubmissionReplyRecord::SENT;
        }

        // Craft can return false after a transport exception. Retry only when
        // the mailer explicitly cancelled or confirmed that it did not send.
        if ($afterSend || ($beforeSend && !$beforeSend->isValid)) {
            return SubmissionReplyRecord::FAILED;
        }

        return SubmissionReplyRecord::UNKNOWN;
    }
}
