<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m230809_081815_AddCategoryToMailingListFields migration.
 */
class m230809_081815_AddCategoryToMailingListFields extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = '{{%freeform_mailing_list_fields}}';
        if (!$this->db->columnExists($table, 'category')) {
            $this->addColumn($table, 'category', $this->string(50));
            $this->createIndex(null, $table, ['mailingListId', 'category']);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $table = '{{%freeform_mailing_list_fields}}';
        if ($this->db->columnExists($table, 'category')) {
            $this->dropColumn($table, 'category');
        }

        return true;
    }
}
