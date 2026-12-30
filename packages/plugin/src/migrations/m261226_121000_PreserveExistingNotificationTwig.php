<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;

class m261226_121000_PreserveExistingNotificationTwig extends Migration
{
    public function safeUp(): bool
    {
        $setting = AdvancedTwig::ATTRIBUTE;
        foreach ([NotificationTemplateRecord::TABLE, NotificationWrapperRecord::TABLE] as $table) {
            if (!$this->db->columnExists($table, $setting)) {
                $this->addColumn($table, $setting, $this->boolean());
            }

            if (!$this->db->getTableSchema($table, true)->getColumn($setting)->allowNull) {
                continue;
            }

            $existingShared = [$setting => null];
            if (NotificationTemplateRecord::TABLE === $table) {
                $existingShared['formId'] = null;
            }

            $this->update($table, [$setting => true], $existingShared);
            $this->update($table, [$setting => false], [$setting => null]);
            $this->alterColumn($table, $setting, $this->boolean()->notNull()->defaultValue(false));
        }

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
