<?php

namespace Solspace\Freeform\Library\AI;

use craft\db\Migration;
use craft\db\Query;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Migrations\ForeignKey;
use Solspace\Freeform\Library\Migrations\Table;
use yii\db\Exception;

class AiFieldFailures
{
    private const TABLE = '{{%freeform_ai_field_failures}}';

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

        $reason = (new Query())->select('reasonCode')->from(self::TABLE)
            ->where(['submissionId' => $submissionId, 'fieldId' => $fieldId])->scalar(\Craft::$app->getDb())
        ;

        return false === $reason ? null : Freeform::t(ActivityContext::REASONS[(int) $reason][0] ?? ActivityContext::REASONS[ActivityContext::AI_FAILED][0]);
    }

    public static function save(?int $submissionId, ?int $fieldId, ?int $reason): void
    {
        if (!$submissionId || !$fieldId) {
            return;
        }

        $key = ['submissionId' => $submissionId, 'fieldId' => $fieldId];
        $command = \Craft::$app->getDb()->createCommand();

        try {
            if (null === $reason) {
                $command->delete(self::TABLE, $key)->execute();
            } else {
                $command->upsert(self::TABLE, $key + ['reasonCode' => $reason], ['reasonCode' => $reason])->execute();
            }
        } catch (Exception) {
            \Craft::warning('Could not update the AI field failure for submission #'.$submissionId.', field #'.$fieldId.'.', __METHOD__);
        }
    }
}
