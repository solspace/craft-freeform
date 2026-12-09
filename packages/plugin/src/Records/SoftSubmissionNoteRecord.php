<?php

namespace Solspace\Freeform\Records;

use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\SubmissionNoteRepository;

/**
 * Eloquent leaf model for `freeform_submission_notes`.
 *
 * Dual path: use when {@see SubmissionNoteRecord::softAvailable()}. Otherwise keep {@see SubmissionNoteRecord}.
 *
 * @property int    $id
 * @property int    $submissionId
 * @property string $note
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 * @property string $uid
 */
class SoftSubmissionNoteRecord extends SoftRecord
{
    use HasUid;

    public const TABLE = 'freeform_submission_notes';

    protected $table = self::TABLE;

    protected $fillable = [
        'submissionId',
        'note',
    ];

    public static function envFlag(): string
    {
        return SubmissionNoteRepository::ENV_FLAG;
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'submissionId' => 'integer',
        ];
    }
}
