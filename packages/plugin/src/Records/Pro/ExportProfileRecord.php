<?php

namespace Solspace\Freeform\Records\Pro;

use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Records\FormRecord;

/**
 * Class ExportProfileRecord.
 *
 * @property ?array $formatting
 * @property int    $id
 * @property int    $formId
 * @property string $name
 * @property int    $limit
 * @property string $dateRange
 * @property string $rangeStart
 * @property string $rangeEnd
 * @property array  $fields
 * @property array  $filters
 * @property ?array $allowedExportTypes
 * @property array  $statuses
 *
 * ActiveQuery typehint → mixed.
 */
class ExportProfileRecord extends Record
{
    public const TABLE = '{{%freeform_export_profiles}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * @return FormRecord
     */
    public function getForm(): mixed
    {
        return $this->hasOne(FormRecord::class, ['id' => 'formId']);
    }

    public function rules(): array
    {
        return [
            [['name'], 'unique'],
            [['name', 'statuses'], 'required'],
            [['rangeStart', 'rangeEnd'], 'validateDate'],
        ];
    }

    public function validateDate($attribute): void
    {
        $value = $this->getAttribute($attribute);

        try {
            new \DateTime($value);
        } catch (\Exception $exception) {
            $this->addError($attribute, 'This is not a valid date');
        }
    }
}
