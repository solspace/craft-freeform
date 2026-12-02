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

namespace Solspace\Freeform\Models\Eloquent;

use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Records\UnfinalizedFileRecord;

/**
 * Eloquent equivalent of {@see UnfinalizedFileRecord} for `freeform_unfinalized_files`.
 *
 * Craft 6 ONLY. Never reference without {@see UnfinalizedFileRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $assetId
 * @property null|string $formToken
 * @property null|string $fieldHandle
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class UnfinalizedFileModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_unfinalized_files';

    protected $table = self::TABLE;

    protected $fillable = [
        'assetId',
        'formToken',
        'fieldHandle',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'assetId' => 'integer',
        ];
    }
}
