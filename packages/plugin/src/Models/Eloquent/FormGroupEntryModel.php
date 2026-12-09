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
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Solspace\Freeform\Records\FormGroupsEntriesRecord;

/**
 * Eloquent equivalent of {@see FormGroupsEntriesRecord} for the
 * `freeform_forms_groups_entries` table. `groupId` → groups (CASCADE),
 * `formId` → `freeform_forms` (CASCADE).
 *
 * Craft 6 ONLY. Never reference it without checking {@see FormGroupRepository::isAvailable()} first.
 *
 * @property int    $id
 * @property string $uid
 * @property int    $groupId
 * @property int    $formId
 * @property int    $order
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class FormGroupEntryModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_groups_entries';

    #[\Override]
    protected $table = self::TABLE;

    #[\Override]
    protected $fillable = [
        'groupId',
        'formId',
        'order',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(FormGroupModel::class, 'groupId');
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(FormModel::class, 'formId');
    }

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'groupId' => 'integer',
            'formId' => 'integer',
            'order' => 'integer',
        ];
    }
}
