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
use Solspace\Freeform\Records\Form\FormNotificationRecord;

/**
 * Eloquent equivalent of {@see FormNotificationRecord} for `freeform_forms_notifications`
 * Builder UIDs are client-supplied — set `$model->uid` before save
 * (HasUid only fills when empty).
 *
 * Craft 6 ONLY. Never reference without {@see FormNotificationRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property string      $class
 * @property int         $formId
 * @property bool        $enabled
 * @property null|string $metadata    JSON string as stored
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class FormNotificationModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_forms_notifications';

    #[\Override]
    protected $table = self::TABLE;

    /** `id` and `uid` are never mass-assignable (uid may be set directly for builder UIDs). */
    #[\Override]
    protected $fillable = [
        'class',
        'formId',
        'enabled',
        'metadata',
    ];

    #[\Override]
    protected $attributes = [
        'enabled' => true,
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'formId' => 'integer',
            'enabled' => 'boolean',
        ];
    }
}
