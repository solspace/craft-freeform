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
use Solspace\Freeform\Records\NotificationLogRecord;

/**
 * Eloquent equivalent of {@see NotificationLogRecord} for `freeform_notification_log`.
 *
 * Craft 6 ONLY. Never reference without {@see NotificationLogRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property string      $type
 * @property null|int    $identifier
 * @property null|string $name
 * @property mixed       $digestDate
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class NotificationLogModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_notification_log';

    protected $table = self::TABLE;

    protected $fillable = [
        'type',
        'identifier',
        'name',
        'digestDate',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
        ];
    }
}
