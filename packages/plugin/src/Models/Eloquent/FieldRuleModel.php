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
use Solspace\Freeform\Records\Rules\FieldRuleRecord;

/**
 * Eloquent equivalent of {@see FieldRuleRecord} for `freeform_rules_fields`
 * Shares primary key with {@see RuleModel}.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int    $id
 * @property int    $fieldId
 * @property string $display
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class FieldRuleModel extends BaseModel
{
    public const TABLE = 'freeform_rules_fields';

    public $incrementing = false;

    protected $table = self::TABLE;

    protected $fillable = [
        'fieldId',
        'display',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'fieldId' => 'integer',
        ];
    }
}
