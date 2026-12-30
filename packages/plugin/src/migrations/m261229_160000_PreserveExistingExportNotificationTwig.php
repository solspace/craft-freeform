<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;

class m261229_160000_PreserveExistingExportNotificationTwig extends Migration
{
    public function safeUp(): bool
    {
        $table = ExportNotificationRecord::TABLE;
        $setting = AdvancedTwig::ATTRIBUTE;
        if (!$this->db->columnExists($table, $setting)) {
            $this->addColumn($table, $setting, $this->boolean());
        }

        if ($this->db->getTableSchema($table, true)->getColumn($setting)->allowNull) {
            $this->update($table, [$setting => true], [$setting => null]);
            $this->alterColumn($table, $setting, $this->boolean()->notNull()->defaultValue(false));
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
