<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Records\Form;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int       $id
 * @property string    $class
 * @property int       $formId
 * @property bool      $enabled
 * @property string    $metadata
 * @property \DateTime $dateCreated
 * @property \DateTime $dateUpdated
 * @property string    $uid
 */
class FormNotificationRecord extends Record
{
    public const TABLE = '{{%freeform_forms_notifications}}';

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

    public function rules(): array
    {
        return [
            [['formId', 'class', 'uid'], 'required'],
        ];
    }

    public function safeAttributes(): array
    {
        return [
            'class',
            'formId',
            'enabled',
            'metadata',
        ];
    }
}
