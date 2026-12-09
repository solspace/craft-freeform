<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m261202_160000_RemoveLegacyCrmFieldUniqueIndex extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $table = 'freeform_crm_fields';
        if (!$this->db->columnExists($table, 'category')) {
            return true;
        }

        foreach (SoftSchema::indexes($table) as $index) {
            if ($index['primary'] || !$index['unique'] || ['integrationId', 'handle'] !== $index['columns']) {
                continue;
            }

            // Keep an index available for the integrationId foreign key.
            $this->createIndexIfMissing($table, ['integrationId', 'category']);

            // PostgreSQL backs a unique constraint with an index of the same name.
            $isConstraint = 'pgsql' === $this->db->getDriverName() && DB::query()->fromRaw('pg_catalog.pg_constraint')
                ->where('contype', 'u')
                ->where('conname', $index['name'])
                ->whereRaw('conrelid = to_regclass(?)', [SoftSchema::quoteTable($table)])
                ->exists()
            ;
            Schema::table($table, static function (Blueprint $blueprint) use ($index, $isConstraint): void {
                if ($isConstraint) {
                    $blueprint->dropUnique($index['name']);
                } else {
                    $blueprint->dropIndex($index['name']);
                }
            });
        }

        return true;
    }

    public function safeDown(): bool
    {
        // Different CRM objects can now have cached fields with the same handle.
        return false;
    }
}
