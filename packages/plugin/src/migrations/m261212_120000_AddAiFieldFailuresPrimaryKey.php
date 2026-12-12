<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;

class m261212_120000_AddAiFieldFailuresPrimaryKey extends Migration
{
    private const TABLE = '{{%freeform_ai_field_failures}}';

    public function safeUp(): bool
    {
        return $this->db->useMaster(function (): bool {
            $schema = $this->db->getTableSchema(self::TABLE, true);
            if (null === $schema) {
                throw new \RuntimeException('The Freeform AI field failures table is missing. Restore the table before applying its primary key migration.');
            }

            if ($this->hasPrimaryKey()) {
                return true;
            }

            if (isset($schema->columns['id'])) {
                throw new \RuntimeException('The Freeform AI field failures table has an id column but no primary key. Review its schema before retrying this migration.');
            }

            $this->addColumn(self::TABLE, 'id', $this->primaryKey());

            return true;
        });
    }

    private function hasPrimaryKey(): bool
    {
        // MySQL 8.0.30+ can hide a real generated primary key from schema metadata.
        $restoreVisibility = $this->db->getIsMysql() && 'OFF' === ($this->db->createCommand(
            "SHOW SESSION VARIABLES WHERE Variable_name = 'show_gipk_in_create_table_and_information_schema'"
        )->queryOne(\PDO::FETCH_NUM)[1] ?? null);

        if ($restoreVisibility) {
            $this->db->createCommand('SET SESSION show_gipk_in_create_table_and_information_schema = ON')->execute();
        }

        try {
            return null !== $this->db->getSchema()->getTablePrimaryKey(self::TABLE, true);
        } finally {
            if ($restoreVisibility) {
                $this->db->createCommand('SET SESSION show_gipk_in_create_table_and_information_schema = OFF')->execute();
            }
        }
    }
}
