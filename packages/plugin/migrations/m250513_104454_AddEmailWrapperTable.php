<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250513_104454_AddEmailWrapperTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if ($this->db->tableExists('{{%freeform_notification_template_wrappers}}')) {
            return true;
        }

        $this->createTable(
            '{{%freeform_notification_template_wrappers}}',
            [
                'id' => $this->primaryKey(),
                'name' => $this->string()->notNull(),
                'handle' => $this->string()->notNull(),
                'description' => $this->text(),
                'content' => $this->longText()->notNull(),
                'dateCreated' => $this->dateTime(),
                'dateUpdated' => $this->dateTime(),
                'uid' => $this->uid(),
            ]
        );

        $this->createIndex(
            'name',
            '{{%freeform_notification_template_wrappers}}',
            ['name'],
            true
        );

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTable('{{%freeform_notification_template_wrappers}}');

        return true;
    }
}
