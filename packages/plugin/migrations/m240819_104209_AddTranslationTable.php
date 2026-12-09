<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m240819_104209_AddTranslationTable migration.
 */
class m240819_104209_AddTranslationTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if ($this->db->tableExists('{{%freeform_forms_translations}}')) {
            Log::warning("Table 'freeform_forms_translations' already exists. Skipping migration.", ['category' => __METHOD__]);

            return true;
        }

        $this->createTable(
            '{{%freeform_forms_translations}}',
            [
                'id' => $this->primaryKey(),
                'formId' => $this->integer()->notNull(),
                'siteId' => $this->integer()->notNull(),
                'translations' => $this->longText()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid()->notNull(),
            ]
        );

        $this->createIndex(
            null,
            '{{%freeform_forms_translations}}',
            ['formId', 'siteId'],
            true
        );

        $this->addForeignKey(
            null,
            '{{%freeform_forms_translations}}',
            ['formId'],
            '{{%freeform_forms}}',
            ['id'],
            'CASCADE'
        );

        $this->addForeignKey(
            null,
            '{{%freeform_forms_translations}}',
            ['siteId'],
            '{{%sites}}',
            ['id'],
            'CASCADE'
        );

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTable('{{%freeform_forms_translations}}');

        return true;
    }
}
