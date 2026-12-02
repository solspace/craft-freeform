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

namespace Solspace\Freeform\Records\Pro\Payments;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Records\IntegrationRecord;

/**
 * @property string $id
 * @property int    $integrationId
 * @property int    $fieldId
 * @property int    $submissionId
 * @property string $resourceId
 * @property string $type
 * @property float  $amount
 * @property string $currency
 * @property string $status
 * @property string $link
 * @property string $metadata
 */
class PaymentRecord extends Record
{
    public const TABLE = '{{%freeform_payments}}';

    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_PENDING = 'pending';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public static function findOneOfClass(string $class, array $condition = []): ?self
    {
        return self::find()
            ->where($condition)
            ->andWhere(['integration.class' => $class])
            ->innerJoin(IntegrationRecord::TABLE.' integration', '[[integration.id]] = [[integrationId]]')
            ->one()
        ;
    }

    /**
     * @return IntegrationRecord
     */
    public function getIntegration(): mixed
    {
        return $this->hasOne(IntegrationRecord::class, ['id' => 'integrationId']);
    }

    /**
     * @return Submission
     */
    public function getSubmission(): mixed
    {
        return $this->hasOne(Submission::class, ['id' => 'submissionId']);
    }

    public function getPaymentMethod(): ?\stdClass
    {
        $metadata = JsonHelper::decode($this->metadata);

        if (!isset($metadata->type)) {
            return null;
        }

        return $metadata;
    }
}
