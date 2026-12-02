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
use Solspace\Freeform\Records\Form\FormIntegrationRecord;

/**
 * Eloquent equivalent of {@see FormIntegrationRecord} for `freeform_forms_integrations`
 * Builder UIDs are client-supplied — set `$model->uid` before save
 * (HasUid only fills when empty).
 *
 * Craft 6 ONLY. Never reference without {@see FormIntegrationRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $formId
 * @property int         $integrationId
 * @property bool        $enabled
 * @property null|string $metadata      JSON string as stored
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class FormIntegrationModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_integrations';

    protected $table = self::TABLE;

    /** `id` and `uid` are never mass-assignable (uid may be set directly for builder UIDs). */
    protected $fillable = [
        'formId',
        'integrationId',
        'enabled',
        'metadata',
    ];

    protected $attributes = [
        'enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'formId' => 'integer',
            'integrationId' => 'integer',
            'enabled' => 'boolean',
        ];
    }
}
