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
use Solspace\Freeform\Records\Rules\RuleRecord;

/**
 * Eloquent equivalent of {@see RuleRecord} for `freeform_rules`.
 * Builder UIDs are client-supplied — set `$model->uid` before save.
 *
 * Craft 6 ONLY. Never reference without {@see RuleRepository::isAvailable()}.
 *
 * @property int    $id
 * @property string $uid
 * @property string $combinator
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class RuleModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_rules';

    protected $table = self::TABLE;

    protected $fillable = [
        'combinator',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
        ];
    }
}
