<?php

namespace Solspace\Freeform\Integrations\Single\UrlParameterTracking\Records;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Library\Persistence\SoftRecordQuery;

/**
 * @property int    $id
 * @property int    $submissionId
 * @property string $name
 * @property string $value
 */
class UrlTrackingParameterRecord extends Record
{
    public const TABLE = '{{%freeform_submissions_tracking_parameters}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /** @return SoftRecordQuery */
    public static function getForSubmission(Submission $submission)
    {
        return self::find()
            ->where(['submissionId' => $submission->id])
            ->orderBy(['name' => \SORT_ASC])
        ;
    }
}
