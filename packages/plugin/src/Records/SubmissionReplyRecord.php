<?php

namespace Solspace\Freeform\Records;

use Illuminate\Database\Eloquent\Builder;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Freeform;

/**
 * @property int     $id
 * @property int     $submissionId
 * @property string  $authorName
 * @property string  $recipient
 * @property ?string $cc
 * @property ?string $bcc
 * @property string  $subject
 * @property string  $body
 * @property string  $status
 * @property ?string $sentByName
 * @property ?int    $sentByUserId
 * @property ?string $sentAt
 * @property string  $requestKey
 * @property int     $attempt
 * @property string  $dateCreated
 * @property string  $dateUpdated
 */
class SubmissionReplyRecord extends Record
{
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const TEST = 'test';
    public const FAILED = 'failed';
    public const UNKNOWN = 'unknown';

    public const TABLE = 'freeform_submission_replies';

    protected $table = self::TABLE;

    public static function sentReplies(): Builder
    {
        return static::query()
            ->where('status', self::SENT)
            ->orderByDesc('sentAt')
            ->orderByDesc('id')
        ;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->dateCreated, new \DateTimeZone('UTC'));
    }

    public function getSentDate(): ?\DateTimeImmutable
    {
        return $this->sentAt ? new \DateTimeImmutable($this->sentAt, new \DateTimeZone('UTC')) : null;
    }

    /** @return string[] */
    public function getCcAddresses(): array
    {
        return json_decode($this->cc ?? '[]', true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @return string[] */
    public function getBccAddresses(): array
    {
        return json_decode($this->bcc ?? '[]', true, flags: \JSON_THROW_ON_ERROR);
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::SENT => Freeform::t('Sent'),
            self::TEST => Freeform::t('Sent in test mode'),
            self::FAILED => Freeform::t('Send failed'),
            self::SENDING => strtotime($this->dateUpdated.' UTC') > time() - 120
                ? Freeform::t('Sending')
                : Freeform::t('Delivery could not be confirmed'),
            default => Freeform::t('Delivery could not be confirmed'),
        };
    }
}
