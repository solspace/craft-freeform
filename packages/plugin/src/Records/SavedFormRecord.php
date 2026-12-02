<?php

namespace Solspace\Freeform\Records;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int    $id
 * @property string $sessionId
 * @property int    $formId
 * @property string $token
 * @property string $payload
 */
class SavedFormRecord extends Record
{
    public const TABLE = '{{%freeform_saved_forms}}';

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
}
