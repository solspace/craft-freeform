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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Solspace\Freeform\Records\FormGroupsRecord;

/**
 * Eloquent equivalent of {@see FormGroupsRecord} for the `freeform_forms_groups`
 * table. `siteId` → `sites` (CASCADE).
 *
 * Craft 6 ONLY. Never reference it without checking {@see FormGroupRepository::isAvailable()} first.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $siteId
 * @property null|string $label
 * @property int         $order
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class FormGroupModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_groups';

    #[\Override]
    protected $table = self::TABLE;

    #[\Override]
    protected $fillable = [
        'siteId',
        'label',
        'order',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(FormGroupEntryModel::class, 'groupId')->orderBy('order');
    }

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'siteId' => 'integer',
            'order' => 'integer',
        ];
    }
}
