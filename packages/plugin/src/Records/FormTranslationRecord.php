<?php

namespace Solspace\Freeform\Records;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int    $id
 * @property int    $formId
 * @property int    $siteId
 * @property string $translations
 */
class FormTranslationRecord extends Record
{
    public static function tableName(): string
    {
        return '{{%freeform_forms_translations}}';
    }

    public function rules(): array
    {
        return [
            [['formId', 'siteId', 'translations'], 'required'],
            [['formId', 'siteId'], 'integer'],
            [['formId', 'siteId'], 'unique', 'targetAttribute' => ['formId', 'siteId']],
        ];
    }
}
