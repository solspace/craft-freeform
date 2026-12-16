<?php

namespace Solspace\Freeform\Records;

use craft\db\ActiveRecord;

/**
 * @property int    $id
 * @property string $sessionId
 * @property int    $formId
 * @property string $token
 * @property string $payload
 * @property ?bool  $countsTowardSessionLimit
 */
class SavedFormRecord extends ActiveRecord
{
    public const TABLE = '{{%freeform_saved_forms}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function beforeSave($insert): bool
    {
        if ($insert) {
            $this->countsTowardSessionLimit = true;
        }

        return parent::beforeSave($insert);
    }
}
