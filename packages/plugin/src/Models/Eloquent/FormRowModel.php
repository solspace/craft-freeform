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
use Solspace\Freeform\Records\Form\FormRowRecord;

/**
 * Eloquent equivalent of {@see FormRowRecord} for `freeform_forms_rows`.
 *
 * Craft 6 ONLY. Never reference without {@see FormRowRepository::isAvailable()}.
 *
 * @property int    $id
 * @property string $uid
 * @property int    $formId
 * @property int    $layoutId
 * @property int    $order
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class FormRowModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_rows';

    protected $table = self::TABLE;

    protected $fillable = [
        'formId',
        'layoutId',
        'order',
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
