<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250730_145058_RemoveUniqueHandleIndexFromNotificationTemplates extends Craft6SchemaMigration
{
    private const TABLE = '{{%freeform_notification_templates}}';

    public function safeUp(): bool
    {
        if ($this->db->columnExists(self::TABLE, 'formId') && $this->db->columnExists(self::TABLE, 'handle')) {
            // find the foreign key name
            $foreignKeys = SoftSchema::foreignKeys(self::TABLE);
            foreach ($foreignKeys as $foreignKey) {
                if ($foreignKey['columns'] === ['formId'] || $foreignKey['columns'] === ['handle']) {
                    $this->dropForeignKey($foreignKey['name'], self::TABLE);

                    break;
                }
            }

            $this->dropIndexIfExists(self::TABLE, ['formId', 'handle'], true);

            $this->createIndex('freeform_notification_templates_formId', self::TABLE, ['formId']);

            $this->addForeignKey(
                null,
                self::TABLE,
                ['formId'],
                '{{%freeform_forms}}',
                ['id'],
                'CASCADE'
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        return true;
    }
}
