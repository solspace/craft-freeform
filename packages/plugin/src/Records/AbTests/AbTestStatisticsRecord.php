<?php

namespace Solspace\Freeform\Records\AbTests;

use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int    $id
 * @property int    $abTestId
 * @property int    $abVariantId
 * @property int    $formId
 * @property string $sessionId
 * @property string $status
 * @property string $lastError
 * @property string $lastField
 */
class AbTestStatisticsRecord extends Record
{
    public const TABLE = '{{%freeform_ab_tests_statistics}}';

    public const STATUS_SERVED = 'served';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_INTERACTED = 'interacted';
    public const STATUS_FAILED = 'failed';

    public static function tableName(): string
    {
        return self::TABLE;
    }
}
