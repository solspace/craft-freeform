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
use Solspace\Freeform\Records\AbTests\AbTestRecord;

/**
 * Eloquent equivalent of {@see AbTestRecord} for `freeform_ab_tests`.
 *
 * Craft 6 ONLY. Never reference without {@see AbTestRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property string      $name
 * @property string      $handle
 * @property null|string $description
 * @property null|string $startDate
 * @property null|string $endDate
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class AbTestModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_ab_tests';

    protected $table = self::TABLE;

    protected $fillable = [
        'name',
        'handle',
        'description',
        'startDate',
        'endDate',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
        ];
    }
}
