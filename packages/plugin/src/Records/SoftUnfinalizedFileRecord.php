<?php

namespace Solspace\Freeform\Records;

use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Models\Eloquent\UnfinalizedFileRepository;

/**
 * Eloquent leaf model for `freeform_unfinalized_files`.
 *
 * Dual path: use when {@see UnfinalizedFileRecord::softAvailable()}. Otherwise keep {@see UnfinalizedFileRecord}.
 *
 * @property int    $id
 * @property int    $assetId
 * @property string $formToken
 * @property string $fieldHandle
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 * @property string $uid
 */
class SoftUnfinalizedFileRecord extends SoftRecord
{
    use HasUid;

    public const TABLE = 'freeform_unfinalized_files';

    protected $table = self::TABLE;

    protected $fillable = [
        'assetId',
        'formToken',
        'fieldHandle',
    ];

    public static function envFlag(): string
    {
        return UnfinalizedFileRepository::ENV_FLAG;
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'assetId' => 'integer',
        ];
    }
}
