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
use Solspace\Freeform\Records\Rules\SubmitFormRuleRecord;

/**
 * Eloquent equivalent of {@see SubmitFormRuleRecord} for `freeform_rules_submit_form`
 * Shares primary key with {@see RuleModel}.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int   $id
 * @property int   $formId
 * @property mixed $dateCreated
 * @property mixed $dateUpdated
 */
class SubmitFormRuleModel extends BaseModel
{
    public const TABLE = 'freeform_rules_submit_form';

    public $incrementing = false;

    protected $table = self::TABLE;

    protected $fillable = [
        'formId',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'formId' => 'integer',
        ];
    }
}
