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
use Solspace\Freeform\Models\Eloquent\FormFieldModel;
use Solspace\Freeform\Records\FormRecord;

/**
 * @property int           $id
 * @property int           $formId
 * @property int           $rowId
 * @property int           $order
 * @property string        $type
 * @property string        $metadata
 * @property \DateTime     $dateCreated
 * @property \DateTime     $dateUpdated
 * @property string        $uid
 * @property FormRecord    $form
 * @property FormRowRecord $row
 *
 * ActiveQuery typehints → mixed (Eloquent twin {@see FormFieldModel} has `form()`).
 */
class FormFieldRecord extends Record
{
    public const TABLE = '{{%freeform_forms_fields}}';

    public ?string $handle = null;

    /** Handles in the complete incoming layout, keyed by field UID. */
    private ?array $layoutHandles = null;

    public function setLayoutHandles(array $handles): void
    {
        $this->layoutHandles = $handles;
    }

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

    public function getForm(): mixed
    {
        return $this->hasOne(FormRecord::class, ['id' => 'formId']);
    }

    public function getRow(): mixed
    {
        return $this->hasOne(FormRowRecord::class, ['id' => 'rowId']);
    }

    public function rules(): array
    {
        return [
            [['formId'], 'required'],
            [['formId'], 'validateFormHandleUniqueness'],
        ];
    }

    public function validateFormHandleUniqueness($attribute): void
    {
        $metadata = $this->metadata;
        if (\is_string($metadata)) {
            $metadata = json_decode($this->metadata);
        }

        if (!isset($metadata->handle)) {
            return;
        }

        // Get the handle from the metadata
        $handle = $metadata->handle;

        if (null !== $this->layoutHandles) {
            // Validate the submitted layout rather than stale database rows:
            // deleted fields and handles renamed in this save no longer collide.
            foreach ($this->layoutHandles as $uid => $otherHandle) {
                if ($uid !== $this->uid && 0 === strcasecmp((string) $handle, (string) $otherHandle)) {
                    $this->addError('handle', 'Handle used more than once.');

                    break;
                }
            }

            return;
        }

        // Check the database for existing records with the same formId and handle
        $exists = self::find()
            ->where(['formId' => $this->formId])
            ->andWhere(['like', 'metadata', '"handle":"'.$handle.'"'])
            ->andWhere(['NOT', ['uid' => $this->uid]])
            ->exists()
        ;

        // If a record exists with the same formId and handle, add an error
        if ($exists) {
            $this->addError('handle', 'Handle used more than once.');
        }
    }
}
