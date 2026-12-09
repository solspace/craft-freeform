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
use Solspace\Freeform\Records\Rules\ButtonRuleRecord;

/**
 * Eloquent equivalent of {@see ButtonRuleRecord} for `freeform_rules_buttons`
 * Shares primary key with {@see RuleModel}.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int    $id
 * @property int    $pageId
 * @property string $button
 * @property string $display
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class ButtonRuleModel extends BaseModel
{
    public const TABLE = 'freeform_rules_buttons';

    public $incrementing = false;

    protected $table = self::TABLE;

    protected $fillable = [
        'pageId',
        'button',
        'display',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'pageId' => 'integer',
        ];
    }
}
