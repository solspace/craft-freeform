<?php

namespace Solspace\Freeform\Records\Notifications;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int       $id
 * @property string    $name
 * @property string    $handle
 * @property string    $content
 * @property string    $description
 * @property \DateTime $dateCreated
 * @property \DateTime $dateUpdated
 * @property string    $uid
 */
class NotificationWrapperRecord extends Record
{
    public const TABLE = '{{%freeform_notification_template_wrappers}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * Hydrates a record from a raw row (e.g. from the Eloquent repository) exactly like `find()` would: same
     * instantiate / populate / `afterFind()` steps, so it is an existing (not new) record that `save()` updates.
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
            [['name', 'handle', 'content'], 'required'],
            [['handle'], 'unique'],
            [
                ['handle'],
                'match',
                'pattern' => '/^[a-zA-Z0-9_-]+$/',
                'message' => 'Use only letters, numbers, and underscores for the handle.',
            ],
        ];
    }

    public function safeAttributes(): array
    {
        return [
            'name',
            'handle',
            'content',
            'description',
        ];
    }
}
