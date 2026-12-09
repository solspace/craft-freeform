<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m251229_161516_FixExportNotificationEnabledColumn extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        if ($this->db->columnExists('{{%freeform_export_notifications}}', 'enabled')) {
            return true;
        }

        $this->addColumn(
            '{{%freeform_export_notifications}}',
            'enabled',
            $this->boolean()->defaultValue(true)->after('profileId')
        );

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
