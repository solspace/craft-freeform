<?php

namespace Solspace\Freeform\Library\AI;

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Migrations\ForeignKey;
use Solspace\Freeform\Library\Migrations\Table;

class AiFieldFailures
{
    private const TABLE = 'freeform_ai_field_failures';

    public static function definition(Migration $migration): Table
    {
        return (new Table('freeform_ai_field_failures'))
            ->addField('id', $migration->primaryKey())
            ->addField('submissionId', $migration->integer()->notNull())
            ->addField('fieldId', $migration->integer()->notNull())
            ->addField('reasonCode', $migration->smallInteger()->notNull())
            ->addIndex(['submissionId', 'fieldId'], true)
            ->addForeignKey('submissionId', 'freeform_submissions', 'id', ForeignKey::CASCADE)
            ->addForeignKey('fieldId', 'freeform_forms_fields', 'id', ForeignKey::CASCADE)
        ;
    }

    public static function message(?int $submissionId, ?int $fieldId): ?string
    {
        if (!$submissionId || !$fieldId) {
            return null;
        }

        $reason = DB::table(self::TABLE)
            ->where(['submissionId' => $submissionId, 'fieldId' => $fieldId])
            ->value('reasonCode')
        ;

        return null === $reason ? null : Freeform::t(ActivityContext::REASONS[(int) $reason][0] ?? ActivityContext::REASONS[ActivityContext::AI_FAILED][0]);
    }

    public static function save(?int $submissionId, ?int $fieldId, ?int $reason): void
    {
        if (!$submissionId || !$fieldId) {
            return;
        }

        $key = ['submissionId' => $submissionId, 'fieldId' => $fieldId];

        try {
            if (null === $reason) {
                DB::table(self::TABLE)->where($key)->delete();

                return;
            }

            $timestamp = gmdate('Y-m-d H:i:s');
            DB::table(self::TABLE)->upsert(
                $key + [
                    'reasonCode' => $reason,
                    'dateCreated' => $timestamp,
                    'dateUpdated' => $timestamp,
                    'uid' => (string) Str::uuid(),
                ],
                ['submissionId', 'fieldId'],
                ['reasonCode', 'dateUpdated'],
            );
        } catch (QueryException) {
            Log::warning('Could not update the AI field failure.', ['submissionId' => $submissionId, 'fieldId' => $fieldId]);
        }
    }
}
