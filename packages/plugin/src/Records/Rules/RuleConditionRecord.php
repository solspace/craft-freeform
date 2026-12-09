<?php

namespace Solspace\Freeform\Records\Rules;

use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Records\Form\FormFieldRecord;

/**
 * @property int             $id
 * @property int             $ruleId
 * @property int             $fieldId
 * @property string          $operator
 * @property string          $value
 * @property \DateTime       $dateCreated
 * @property \DateTime       $dateUpdated
 * @property string          $uid
 * @property FormFieldRecord $field
 *
 * ActiveQuery typehint → mixed. Timestamps via beforeSave
 */
class RuleConditionRecord extends Record
{
    public const TABLE = '{{%freeform_rules_conditions}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function beforeSave($insert): bool
    {
        $now = (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        if ($insert) {
            $this->dateCreated = $now;
        }
        $this->dateUpdated = $now;

        return parent::beforeSave($insert);
    }

    public function getField(): mixed
    {
        return $this->hasOne(FormFieldRecord::class, ['id' => 'fieldId']);
    }

    public function rules(): array
    {
        return [
            [['ruleId', 'fieldId', 'operator'], 'required'],
        ];
    }

    public function safeAttributes(): array
    {
        return [
            'ruleId',
            'fieldId',
            'operator',
            'value',
        ];
    }
}
