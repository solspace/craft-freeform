<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250121_085946_AddForeignKeyToAssetsInUnfinalizedAssets extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $this->addForeignKey(
            null,
            '{{%freeform_unfinalized_files}}',
            ['assetId'],
            '{{%assets}}',
            ['id'],
            'CASCADE',
            'CASCADE'
        );

        return true;
    }

    public function safeDown(): bool
    {
        $foreignKeys = SoftSchema::foreignKeys('{{%freeform_unfinalized_files}}');
        foreach ($foreignKeys as $foreignKey) {
            if ($foreignKey['columns'] === ['assetId']) {
                $this->dropForeignKey($foreignKey['name'], '{{%freeform_unfinalized_files}}');
            }
        }

        return true;
    }
}
