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
use Solspace\Freeform\Records\FavoriteFieldRecord;

/**
 * Eloquent equivalent of {@see FavoriteFieldRecord} for the
 * `freeform_favorite_fields` table. `userId` → `users` (CASCADE, nullable).
 *
 * Craft 6 ONLY. Never reference it without checking {@see FavoriteFieldRepository::isAvailable()} first.
 *
 * @property int         $id
 * @property string      $uid
 * @property null|int    $userId
 * @property string      $label
 * @property string      $type        field class
 * @property null|string $metadata    JSON string as stored
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class FavoriteFieldModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_favorite_fields';

    #[\Override]
    protected $table = self::TABLE;

    #[\Override]
    protected $fillable = [
        'userId',
        'label',
        'type',
        'metadata',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'userId' => 'integer',
        ];
    }
}
