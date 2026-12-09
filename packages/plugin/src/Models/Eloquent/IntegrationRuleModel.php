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
use Solspace\Freeform\Records\Rules\IntegrationRuleRecord;

/**
 * Eloquent equivalent of {@see IntegrationRuleRecord} for `freeform_rules_integrations`
 * Shares primary key with {@see RuleModel}.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int   $id
 * @property int   $integrationId
 * @property bool  $push
 * @property mixed $dateCreated
 * @property mixed $dateUpdated
 */
class IntegrationRuleModel extends BaseModel
{
    public const TABLE = 'freeform_rules_integrations';

    public $incrementing = false;

    protected $table = self::TABLE;

    protected $fillable = [
        'integrationId',
        'push',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'integrationId' => 'integer',
            'push' => 'boolean',
        ];
    }
}
