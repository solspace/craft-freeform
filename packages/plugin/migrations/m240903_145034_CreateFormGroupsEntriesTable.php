<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Migrations\ForeignKey;

/**
 * m240903_145034_CreateFormGroupsEntriesTable migration.
 */
class m240903_145034_CreateFormGroupsEntriesTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if ($this->db->tableExists('{{%freeform_forms_groups_entries}}')) {
            Log::warning("Table 'freeform_forms_groups_entries' already exists. Skipping migration.", ['category' => __METHOD__]);

            return true;
        }

        $this->createTable(
            '{{%freeform_forms_groups_entries}}',
            [
                'id' => $this->primaryKey(),
                'groupId' => $this->integer()->notNull(),
                'formId' => $this->integer()->notNull(),
                'order' => $this->integer()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid()->notNull(),
            ]
        );

        $this->addForeignKey(
            null,
            '{{%freeform_forms_groups_entries}}',
            'groupId',
            '{{%freeform_forms_groups}}',
            'id',
            ForeignKey::CASCADE
        );

        $this->addForeignKey(
            null,
            '{{%freeform_forms_groups_entries}}',
            'formId',
            '{{%freeform_forms}}',
            'id',
            ForeignKey::CASCADE
        );

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTable('{{%freeform_forms_groups_entries}}');

        return true;
    }
}
