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
use Solspace\Freeform\Records\Rules\RuleConditionRecord;

/**
 * Eloquent equivalent of {@see RuleConditionRecord} for `freeform_rules_conditions`
 * Condition UIDs are client-supplied when present.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $ruleId
 * @property int         $fieldId
 * @property string      $operator
 * @property null|string $value
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class RuleConditionModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_rules_conditions';

    protected $table = self::TABLE;

    protected $fillable = [
        'ruleId',
        'fieldId',
        'operator',
        'value',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'ruleId' => 'integer',
            'fieldId' => 'integer',
        ];
    }
}
