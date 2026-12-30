<?php

namespace Solspace\Freeform\Records\Pro;

use craft\db\ActiveRecord;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\CronExpressionHelper;
use Solspace\Freeform\Library\Helpers\JsonHelper;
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
 * @property bool   $allowAdvancedTwig
 */
class ExportNotificationRecord extends ActiveRecord
{
    public const TABLE = '{{%freeform_export_notifications}}';
    public const TEMPLATE_FIELDS = ['fileName', 'subject', 'message'];

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function getProfile(): ?ExportProfileModel
    {
        return $this->profileId ? Freeform::getInstance()->exportProfiles->getProfileById($this->profileId) : null;
    }

    public function getRecipientArray(): array
    {
        return JsonHelper::decode($this->recipients) ?? [];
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
        ];
    }

    public function rules(): array
    {
        return [
            [['name'], 'unique'],
            [['name', 'fileType', 'frequency', 'profileId'], 'required'],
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
