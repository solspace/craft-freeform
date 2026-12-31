<?php

namespace Solspace\Freeform\Records\Pro;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\CronExpressionHelper;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Models\Pro\ExportProfileModel;

/**
 * @property int    $id
 * @property int    $profileId
 * @property bool   $enabled
 * @property string $name
 * @property string $fileType
 * @property string $fileName
 * @property string $frequency
 * @property string $cronExpression
 * @property string $recipients
 * @property string $subject
 * @property string $message
 * @property string $messageFormat
 */
class ExportNotificationRecord extends Record
{
    public const TABLE = '{{%freeform_export_notifications}}';
    public const FORMAT_HTML = 'html';
    public const FORMAT_MARKDOWN = 'markdown';
    public const TWIG_FIELDS = ['subject', 'message', 'fileName'];

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * Hydrates a record from a raw row (e.g. Eloquent repository) like `find()` would.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $record = static::instantiate($row);
        static::populateRecord($record, $row);
        $record->afterFind();

        return $record;
    }

    public function getProfile(): ?ExportProfileModel
    {
        return $this->profileId ? Freeform::getInstance()->exportProfiles->getProfileById($this->profileId) : null;
    }

    public function getRecipientArray(): array
    {
        return JsonHelper::decode($this->recipients) ?? [];
    }

    public function getMessageFormat(): string
    {
        return $this->getAttribute('messageFormat') === self::FORMAT_MARKDOWN ? self::FORMAT_MARKDOWN : self::FORMAT_HTML;
    }

    public function safeAttributes(): array
    {
        return [
            'profileId',
            'enabled',
            'name',
            'fileType',
            'fileName',
            'frequency',
            'cronExpression',
            'recipients',
            'subject',
            'message',
            'messageFormat',
        ];
    }

    public function rules(): array
    {
        return [
            [['name'], 'unique'],
            [['name', 'fileType', 'frequency', 'profileId'], 'required'],
            [['messageFormat'], 'in', 'range' => [self::FORMAT_HTML, self::FORMAT_MARKDOWN], 'strict' => true],
            [['cronExpression'], 'validateCronExpression', 'skipOnEmpty' => false],
            [['fileType'], 'validateFileType'],
        ];
    }

    public function validateFileType(string $attribute): void
    {
        $profile = $this->getProfile();
        if (!$profile) {
            $this->addError('profileId', Freeform::t('Select a valid export profile.'));

            return;
        }

        if (!Freeform::getInstance()->exportProfiles->isExportTypeAllowed($profile, (string) $this->fileType)) {
            $this->addError($attribute, Freeform::t('This file type is not allowed by the selected export profile.'));
        }
    }

    public function validateCronExpression(string $attribute): void
    {
        if ('custom' !== $this->frequency) {
            return;
        }

        $expression = trim((string) $this->getAttribute($attribute));
        if ('' === $expression) {
            $this->addError($attribute, Freeform::t('A cron expression is required for a custom schedule.'));

            return;
        }

        if (!CronExpressionHelper::isValid($expression)) {
            $this->addError($attribute, Freeform::t('Enter a valid five-part cron expression.'));
        }
    }
}
