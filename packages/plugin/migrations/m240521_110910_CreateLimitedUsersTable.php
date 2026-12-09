<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m240521_110910_CreateLimitedUsersTable migration.
 */
class m240521_110910_CreateLimitedUsersTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->createTable('{{%freeform_limited_users}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string()->notNull(),
            'description' => $this->text()->notNull(),
            'settings' => $this->longText()->notNull(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTable('{{%freeform_limited_users}}');

        return true;
    }
}
