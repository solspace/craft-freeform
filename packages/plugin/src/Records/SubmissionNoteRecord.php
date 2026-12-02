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

namespace Solspace\Freeform\Records;

use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Models\Eloquent\SubmissionNoteRepository;

/**
 * Class IntegrationsQueueRecord.
 *
 * @property int    $id
 * @property int    $submissionId
 * @property string $note
 */
class SubmissionNoteRecord extends Record
{
    public const TABLE = '{{%freeform_submission_notes}}';

    public const NOTE_FIELD_NAME = 'freeform-submission-note';

    /**
     * Eloquent leaf model.
     * Prefer {@see SoftSubmissionNoteRecord} when true; keep this AR path when false.
     */
    public static function softAvailable(): bool
    {
        if (!EloquentFlags::isAvailable(SubmissionNoteRepository::ENV_FLAG)) {
            return false;
        }

        return class_exists(SoftSubmissionNoteRecord::class);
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
}
