<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;

class m261230_173000_PreserveExistingNotificationTwig extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $column = NotificationTemplateTwig::ATTRIBUTE;
        foreach ([NotificationTemplateRecord::TABLE, NotificationWrapperRecord::TABLE] as $table) {
            if (!$this->db->columnExists($table, $column)) {
                $this->addColumn($table, $column, $this->boolean());
            }

            $rows = DB::table(SoftSchema::softName($table))->whereNull($column);
            $existing = clone $rows;
            if (NotificationTemplateRecord::TABLE === $table) {
                $existing->whereNull('formId');
            }
            $existing->update([$column => true]);
            $rows->update([$column => false]);
            $this->alterColumn($table, $column, $this->boolean()->notNull()->defaultValue(false));
        }

        return true;
    }
}
