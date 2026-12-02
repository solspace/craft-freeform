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
use Solspace\Freeform\Records\FieldTypeGroupRecord;

/**
 * Eloquent equivalent of {@see FieldTypeGroupRecord} for `freeform_fields_type_groups`.
 *
 * Craft 6 ONLY. Never reference without {@see FieldTypeGroupRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property null|string $color
 * @property null|string $label
 * @property null|string $types
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class FieldTypeGroupModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_fields_type_groups';

    protected $table = self::TABLE;

    protected $fillable = [
        'color',
        'label',
        'types',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
        ];
    }
}
