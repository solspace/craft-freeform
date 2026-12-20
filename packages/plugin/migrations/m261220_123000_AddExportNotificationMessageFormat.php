<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;

class m261220_123000_AddExportNotificationMessageFormat extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = ExportNotificationRecord::TABLE;
        if (!$this->db->columnExists($table, 'messageFormat')) {
            $this->addColumn($table, 'messageFormat', $this->string(8)->notNull()->defaultValue(ExportNotificationRecord::FORMAT_HTML));
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
