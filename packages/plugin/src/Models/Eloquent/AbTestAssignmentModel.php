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
use Solspace\Freeform\Records\AbTests\AbTestAssignmentRecord;

/**
 * Eloquent equivalent of {@see AbTestAssignmentRecord} for `freeform_ab_tests_assignments`.
 *
 * Craft 6 ONLY. Never reference without {@see AbTestAssignmentRepository::isAvailable()}.
 *
 * @property int    $id
 * @property string $uid
 * @property int    $userId
 * @property int    $abTestId
 * @property int    $abVariantId
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class AbTestAssignmentModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_ab_tests_assignments';

    protected $table = self::TABLE;

    protected $fillable = [
        'userId',
        'abTestId',
        'abVariantId',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'userId' => 'integer',
            'abTestId' => 'integer',
            'abVariantId' => 'integer',
        ];
    }
}
