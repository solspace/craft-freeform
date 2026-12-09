<?php

namespace Solspace\Freeform\Records\AbTests;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int    $id
 * @property string $name
 * @property string $handle
 * @property string $description
 * @property string $startDate
 * @property string $endDate
 *
 * ActiveQuery typehint → mixed.
 */
class AbTestRecord extends Record
{
    public const TABLE = '{{%freeform_ab_tests}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function rules(): array
    {
        return [
            [['name', 'handle'], 'required'],
            [['handle'], 'unique'],
        ];
    }

    public function getVariants(): mixed
    {
        return $this->hasMany(AbTestVariantRecord::class, ['abTestId' => 'id']);
    }
}
