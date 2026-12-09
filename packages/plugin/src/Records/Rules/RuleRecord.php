<?php

namespace Solspace\Freeform\Records\Rules;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int                   $id
 * @property string                $combinator
 * @property \DateTime             $dateCreated
 * @property \DateTime             $dateUpdated
 * @property string                $uid
 * @property RuleConditionRecord[] $conditions
 */
class RuleRecord extends Record
{
    public const TABLE = '{{%freeform_rules}}';

    public static function primaryKey(): array
    {
        return ['id'];
    }

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function getConditions(): mixed
    {
        return $this->hasMany(RuleConditionRecord::class, ['ruleId' => 'id']);
    }

    public function rules(): array
    {
        return [
            [['combinator'], 'required'],
        ];
    }

    public function safeAttributes(): array
    {
        return ['combinator'];
    }
}
