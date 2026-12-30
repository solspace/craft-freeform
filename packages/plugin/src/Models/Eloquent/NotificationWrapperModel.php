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
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;

/**
 * Eloquent equivalent of {@see NotificationWrapperRecord} for the
 * `freeform_notification_template_wrappers` table.
 *
 * Craft 6 ONLY. Never reference it without checking {@see NotificationWrapperRepository::isAvailable()} first.
 *
 * @property int         $id
 * @property string      $uid
 * @property string      $name
 * @property string      $handle
 * @property null|string $description
 * @property string      $content
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class NotificationWrapperModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_notification_template_wrappers';

    #[\Override]
    protected $table = self::TABLE;

    #[\Override]
    protected $fillable = [
        'name',
        'handle',
        'description',
        'content',
        'allowAdvancedTwig',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'allowAdvancedTwig' => 'boolean',
        ];
    }
}
