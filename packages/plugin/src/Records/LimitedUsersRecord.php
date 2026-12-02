<?php

namespace Solspace\Freeform\Records;

use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Models\Eloquent\LimitedUsersRepository;

/**
 * @property int    $id
 * @property string $name
 * @property string $description
 * @property string $settings
 */
class LimitedUsersRecord extends Record
{
    public const TABLE = '{{%freeform_limited_users}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * Eloquent leaf model. Safe on Craft 5: never autoloads
     * classes unless {@see EloquentFlags::isAvailable()} already confirmed BaseModel exists.
     *
     * When true, prefer {@see SoftLimitedUsersRecord} for find/save. When false (`FREEFORM_ELOQUENT=0`
     * or Craft 5), keep this ActiveRecord path.
     */
    public static function softAvailable(): bool
    {
        if (!EloquentFlags::isAvailable(LimitedUsersRepository::ENV_FLAG)) {
            return false;
        }

        return class_exists(SoftLimitedUsersRecord::class);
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

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'unique'],
        ];
    }
}
