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
use Solspace\Freeform\Records\Rules\PageRuleRecord;

/**
 * Eloquent equivalent of {@see PageRuleRecord} for `freeform_rules_pages`
 * Shares primary key with {@see RuleModel}.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int   $id
 * @property int   $pageId
 * @property mixed $dateCreated
 * @property mixed $dateUpdated
 */
class PageRuleModel extends BaseModel
{
    public const TABLE = 'freeform_rules_pages';

    public $incrementing = false;

    protected $table = self::TABLE;

    protected $fillable = [
        'pageId',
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
