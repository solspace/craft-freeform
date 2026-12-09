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
use Solspace\Freeform\Records\Form\FormLayoutRecord;

/**
 * Eloquent equivalent of {@see FormLayoutRecord} for `freeform_forms_layouts`.
 *
 * Craft 6 ONLY. Never reference without {@see FormLayoutRepository::isAvailable()}.
 *
 * @property int    $id
 * @property string $uid
 * @property int    $formId
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class FormLayoutModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_layouts';

    protected $table = self::TABLE;

    protected $fillable = [
        'formId',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'formId' => 'integer',
        ];
    }
}
