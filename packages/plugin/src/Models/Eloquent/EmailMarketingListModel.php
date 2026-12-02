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
use Solspace\Freeform\Records\EmailMarketingListRecord;

/**
 * Eloquent equivalent of {@see EmailMarketingListRecord} for `freeform_email_marketing_lists`.
 *
 * Craft 6 ONLY. Never reference without {@see EmailMarketingListRepository::isAvailable()}.
 *
 * @property int      $id
 * @property string   $uid
 * @property int      $integrationId
 * @property string   $resourceId
 * @property string   $name
 * @property null|int $memberCount
 * @property mixed    $dateCreated
 * @property mixed    $dateUpdated
 */
class EmailMarketingListModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_email_marketing_lists';

    protected $table = self::TABLE;

    protected $fillable = [
        'integrationId',
        'resourceId',
        'name',
        'memberCount',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'integrationId' => 'integer',
            'memberCount' => 'integer',
        ];
    }
}
