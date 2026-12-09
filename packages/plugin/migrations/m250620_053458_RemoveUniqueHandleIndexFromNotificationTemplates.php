<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250620_053458_RemoveUniqueHandleIndexFromNotificationTemplates extends Craft6SchemaMigration
{
    private string $tableName = '{{%freeform_notification_templates}}';

    public function safeUp(): bool
    {
        $indexes = SoftSchema::indexes($this->tableName);
        foreach ($indexes as $index) {
            if ($index['unique'] && 1 === \count($index['columns']) && 'handle' === $index['columns'][0]) {
                $this->dropIndex($index['name'], $this->tableName);

                break;
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
