<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

/**
 * m240111_162954_RemoveStatisticsWidgetFromWidgetsTable migration.
 */
class m240111_162954_RemoveStatisticsWidgetFromWidgetsTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->delete('widgets', ['type' => 'Solspace\Freeform\Widgets\StatisticsWidget']);

        return true;
    }

    public function safeDown(): bool
    {
        echo "m240111_162954_RemoveStatisticsWidgetFromWidgetsTable cannot be reverted.\n";

        return false;
    }
}
