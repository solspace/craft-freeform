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
use Solspace\Freeform\Records\AbTests\AbTestStatisticsRecord;

/**
 * Eloquent equivalent of {@see AbTestStatisticsRecord} for `freeform_ab_tests_statistics`.
 *
 * Craft 6 ONLY. Never reference without {@see AbTestStatisticsRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $abTestId
 * @property int         $abVariantId
 * @property int         $formId
 * @property string      $sessionId
 * @property string      $status
 * @property null|string $lastError
 * @property null|string $lastField
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class AbTestStatisticsModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_ab_tests_statistics';

    protected $table = self::TABLE;

    protected $fillable = [
        'abTestId',
        'abVariantId',
        'formId',
        'sessionId',
        'status',
        'lastError',
        'lastField',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'abTestId' => 'integer',
            'abVariantId' => 'integer',
            'formId' => 'integer',
        ];
    }
}
