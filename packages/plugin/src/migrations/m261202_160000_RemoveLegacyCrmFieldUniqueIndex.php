<?php

namespace Solspace\Freeform\migrations;

use craft\db\Migration;

class m261202_160000_RemoveLegacyCrmFieldUniqueIndex extends Migration
{
    public function safeUp(): bool
    {
        $table = '{{%freeform_crm_fields}}';
        $schema = $this->db->getSchema();
        $tableSchema = $schema->getTableSchema($table, true);
        if (!$tableSchema || !$tableSchema->getColumn('category')) {
            return true;
        }

        foreach ($schema->getTableIndexes($table, true) as $index) {
            if ($index->isPrimary || !$index->isUnique || ['integrationId', 'handle'] !== $index->columnNames) {
                continue;
            }

            // Keep an index available for the integrationId foreign key before removing the legacy index.
            $this->createIndexIfMissing($table, ['integrationId', 'category']);

            if ($this->db->getIsPgsql() && \in_array($index->name, array_column($schema->getTableUniques($table, true), 'name'), true)) {
                $this->db->createCommand()->dropUnique($index->name, $table)->execute();
            } else {
                $this->dropIndex($index->name, $table);
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        // Different CRM objects can now have cached fields with the same handle.
        return false;
    }
}
