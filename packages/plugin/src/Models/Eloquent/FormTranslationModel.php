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
use Solspace\Freeform\Records\FormTranslationRecord;

/**
 * Eloquent equivalent of {@see FormTranslationRecord} for `freeform_forms_translations`.
 *
 * Craft 6 ONLY. Never reference without {@see FormTranslationRepository::isAvailable()}.
 *
 * @property int    $id
 * @property string $uid
 * @property int    $formId
 * @property int    $siteId
 * @property string $translations
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class FormTranslationModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_translations';

    protected $table = self::TABLE;

    protected $fillable = [
        'formId',
        'siteId',
        'translations',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'formId' => 'integer',
            'siteId' => 'integer',
        ];
    }
}
