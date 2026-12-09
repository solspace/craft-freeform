<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\Records;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int    $id
 * @property int    $userId
 * @property int    $fieldId
 * @property string $chartType
 * @property string $dateCreated
 * @property string $dateUpdated
 * @property string $uid
 */
class SurveyPreferencesRecord extends Record
{
    public const TABLE = '{{%freeform_survey_preferences}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }
}
