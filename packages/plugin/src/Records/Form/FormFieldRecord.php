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

use craft\db\ActiveRecord;
use Solspace\Freeform\Records\FormRecord;
use yii\db\ActiveQuery;

/**
 * @property int           $id
 * @property int           $formId
 * @property int           $rowId
 * @property int           $order
 * @property string        $type
 * @property string        $metadata
 * @property bool          $allowAdvancedUploadLocationTwig
 * @property bool          $allowAdvancedPaymentTwig
 * @property \DateTime     $dateCreated
 * @property \DateTime     $dateUpdated
 * @property string        $uid
 * @property FormRecord    $form
 * @property FormRowRecord $row
 */
class FormFieldRecord extends ActiveRecord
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

    public function getForm(): ActiveQuery
    {
        return $this->hasOne(FormRecord::class, ['id' => 'formId']);
    }

    public function getRow(): ActiveQuery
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
