<?php

namespace Solspace\Freeform\Records\AbTests;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int                 $id
 * @property int                 $userId
 * @property int                 $abTestId
 * @property int                 $abVariantId
 * @property AbTestVariantRecord $abTestVariant
 */
class AbTestAssignmentRecord extends Record
{
    public const TABLE = '{{%freeform_ab_tests_assignments}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function getAbTestVariant(): mixed
    {
        return $this->hasOne(AbTestVariantRecord::class, ['id' => 'abVariantId']);
    }
}
