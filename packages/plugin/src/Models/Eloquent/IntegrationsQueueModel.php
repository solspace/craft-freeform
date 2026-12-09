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
use Solspace\Freeform\Records\IntegrationsQueueRecord;

/**
 * Eloquent equivalent of {@see IntegrationsQueueRecord} for `freeform_integrations_queue`.
 *
 * Craft 6 ONLY. Never reference without {@see IntegrationsQueueRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $submissionId
 * @property null|string $fieldHash
 * @property null|string $integrationType
 * @property null|string $status
 * @property null|string $fieldValuesJson
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class IntegrationsQueueModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_integrations_queue';

    protected $table = self::TABLE;

    protected $fillable = [
        'submissionId',
        'fieldHash',
        'integrationType',
        'status',
        'fieldValuesJson',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'submissionId' => 'integer',
        ];
    }
}
