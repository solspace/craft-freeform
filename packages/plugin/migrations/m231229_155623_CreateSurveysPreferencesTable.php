<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Migrations\ForeignKey;

class m231229_155623_CreateSurveysPreferencesTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->createTable(
            '{{%freeform_survey_preferences}}',
            [
                'id' => $this->primaryKey(),
                'userId' => $this->integer()->notNull(),
                'fieldId' => $this->integer()->notNull(),
                'chartType' => $this->string(200)->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]
        );

        $this->addForeignKey(
            null,
            '{{%freeform_survey_preferences}}',
            'userId',
            '{{%users}}',
            'id',
            ForeignKey::CASCADE,
        );

        $this->addForeignKey(
            null,
            '{{%freeform_survey_preferences}}',
            'fieldId',
            '{{%freeform_forms_fields}}',
            'id',
            ForeignKey::CASCADE,
        );

        $this->update(
            '{{%freeform_forms}}',
            ['type' => 'Solspace\Freeform\Bundles\Form\Types\Surveys\Survey'],
            ['type' => 'Solspace\SurveysPolls\FormTypes\Survey'],
        );

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTable('{{%freeform_survey_preferences}}');

        return true;
    }
}
