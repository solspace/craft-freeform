<?php

namespace Solspace\Freeform\migrations;

use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;
use Solspace\Freeform\Library\Migrations\ForeignKey;

class m240110_111258_ChangeFormFieldRowForeignKey extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        foreach (SoftSchema::foreignKeys('{{%freeform_forms_fields}}') as $foreignKey) {
            if ($foreignKey['foreign_table'] !== SoftSchema::rawName('freeform_forms_rows')
                || $foreignKey['columns'] !== ['rowId']
                || $foreignKey['foreign_columns'] !== ['id']
            ) {
                continue;
            }

            $this->dropForeignKey($foreignKey['name'], '{{%freeform_forms_fields}}');

            $this->alterColumn(
                '{{%freeform_forms_fields}}',
                'rowId',
                $this->integer()->null()
            );

            $this->addForeignKey(
                null,
                '{{%freeform_forms_fields}}',
                'rowId',
                '{{%freeform_forms_rows}}',
                'id',
                ForeignKey::SET_NULL,
            );

            break;
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m240110_111258_ChangeFormFieldRowForeignKey cannot be reverted.\n";

        return false;
    }
}
