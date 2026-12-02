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
use Solspace\Freeform\Records\Form\FormPageRecord;

/**
 * Eloquent equivalent of {@see FormPageRecord} for `freeform_forms_pages`
 * Builder UIDs are client-supplied — set `$model->uid` before save
 * (HasUid only fills when empty).
 *
 * Craft 6 ONLY. Never reference without {@see FormPageRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $formId
 * @property int         $layoutId
 * @property null|string $label
 * @property null|int    $order
 * @property null|string $metadata    JSON string as stored
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class FormPageModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_pages';

    protected $table = self::TABLE;

    /** `id` and `uid` are never mass-assignable (uid may be set directly for builder UIDs). */
    protected $fillable = [
        'formId',
        'layoutId',
        'label',
        'order',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'formId' => 'integer',
            'layoutId' => 'integer',
            'order' => 'integer',
        ];
    }
}
