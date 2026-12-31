<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;

class m261230_200000_PreserveExistingExportNotificationTwig extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = ExportNotificationRecord::TABLE;
        $column = NotificationTemplateTwig::ATTRIBUTE;
        if (!$this->db->columnExists($table, $column)) {
            $this->addColumn($table, $column, $this->boolean());
        }

        DB::table(SoftSchema::softName($table))->whereNull($column)->update([$column => true]);
        $this->alterColumn($table, $column, $this->boolean()->notNull()->defaultValue(false));

        return true;
    }
}
