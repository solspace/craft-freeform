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
use Solspace\Freeform\Records\AbTests\AbTestVariantRecord;

/**
 * Eloquent equivalent of {@see AbTestVariantRecord} for `freeform_ab_tests_variants`.
 *
 * Craft 6 ONLY. Never reference without {@see AbTestRepository::isAvailable()}.
 *
 * @property int    $id
 * @property string $uid
 * @property int    $abTestId
 * @property int    $formId
 * @property int    $weight
 * @property mixed  $dateCreated
 * @property mixed  $dateUpdated
 */
class AbTestVariantModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_ab_tests_variants';

    protected $table = self::TABLE;

    protected $fillable = [
        'abTestId',
        'formId',
        'weight',
    ];

    #[\Override]
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'abTestId' => 'integer',
            'formId' => 'integer',
            'weight' => 'integer',
        ];
    }
}
