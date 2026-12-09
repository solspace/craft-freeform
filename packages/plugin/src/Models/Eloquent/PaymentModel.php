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
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;

/**
 * Eloquent equivalent of {@see PaymentRecord} for `freeform_payments`.
 *
 * Craft 6 ONLY. Never reference without {@see PaymentRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $integrationId
 * @property null|int    $fieldId
 * @property int         $submissionId
 * @property null|string $resourceId
 * @property null|string $type
 * @property null|float  $amount
 * @property null|string $currency
 * @property null|string $status
 * @property null|string $link
 * @property null|string $metadata
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class PaymentModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_payments';

    protected $table = self::TABLE;

    protected $fillable = [
        'integrationId',
        'fieldId',
        'submissionId',
        'resourceId',
        'type',
        'amount',
        'currency',
        'status',
        'link',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'integrationId' => 'integer',
            'fieldId' => 'integer',
            'submissionId' => 'integer',
            'amount' => 'float',
        ];
    }
}
