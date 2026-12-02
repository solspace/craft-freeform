<?php

namespace Solspace\Freeform\Elements\Native;

use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;

/**
 * Read-only Eloquent view of the `freeform_submissions` base table (the per-form
 * `freeform_submissions_<handle>` content tables are NOT modelled; they are dynamic columns that
 * `SubmissionQuery` joins in).
 *
 * Craft 6 ONLY. Never reference it on Craft 5 (see {@see EloquentFlags::isSupported()}).
 *
 * @property int         $id            primary key AND foreign key to `elements.id` (this is the's core problem)
 * @property int         $incrementalId
 * @property null|int    $userId
 * @property null|int    $statusId
 * @property int         $formId
 * @property string      $token
 * @property null|string $ip
 * @property null|string $sourceUrl
 * @property bool        $isSpam
 * @property bool        $isHidden
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 * @property string      $uid
 */
class SubmissionSpikeModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_submissions';

    #[\Override]
    protected $table = self::TABLE;

    /** The never writes `id`/`uid`; everything else is writable for the sync round-trip test. */
    #[\Override]
    protected $fillable = [
        'incrementalId',
        'userId',
        'statusId',
        'formId',
        'token',
        'ip',
        'sourceUrl',
        'isSpam',
        'isHidden',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'incrementalId' => 'integer',
            'userId' => 'integer',
            'statusId' => 'integer',
            'formId' => 'integer',
            'isSpam' => 'boolean',
            'isHidden' => 'boolean',
        ];
    }
}
