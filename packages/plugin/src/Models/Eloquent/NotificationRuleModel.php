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
use Solspace\Freeform\Records\Rules\NotificationRuleRecord;

/**
 * Eloquent equivalent of {@see NotificationRuleRecord} for `freeform_rules_notifications`
 * Shares primary key with {@see RuleModel}.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int   $id
 * @property int   $notificationId
 * @property bool  $send
 * @property mixed $dateCreated
 * @property mixed $dateUpdated
 */
class NotificationRuleModel extends BaseModel
{
    public const TABLE = 'freeform_rules_notifications';

    public $incrementing = false;

    protected $table = self::TABLE;

    protected $fillable = [
        'notificationId',
        'send',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'notificationId' => 'integer',
            'send' => 'boolean',
        ];
    }
}
