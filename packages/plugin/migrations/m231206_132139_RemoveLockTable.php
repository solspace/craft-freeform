<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m231206_132139_RemoveLockTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->dropTable('{{%freeform_lock}}');

        return true;
    }

    public function safeDown(): bool
    {
        $this->createTable(
            '{{%freeform_lock}}',
            [
                'id' => $this->primaryKey(),
                'key' => $this->string()->notNull(),
            ],
        );

        $this->createIndex(null, '{{%freeform_lock}}', ['key', 'dateCreated'], true);
        $this->createIndex(null, '{{%freeform_lock}}', ['dateCreated']);

        return true;
    }
}
