<?php

namespace Solspace\Freeform\migrations;

use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\Craft6SchemaMigration;

class m250724_111642_AddDigestDateToNotificationLogTable extends Craft6SchemaMigration
{
    public function safeUp(): bool
    {
        $column = 'digestDate';
        $table = '{{%freeform_notification_log}}';
        $indexName = 'freeform_notification_log_type_digestDate_unique_idx';

        // Check if table exists before touching anything
        $schema = $this->db->getTableSchema($table);
        if (!$schema) {
            Log::warning("Skipping digestDate migration: {$table} does not exist", ['category' => __METHOD__]);

            return true;
        }

        $dateCreated = SoftSchema::quoteColumn('dateCreated');
        $castDateExpr = 'sqlite' === $this->db->getDriverName() ? "DATE({$dateCreated})" : "CAST({$dateCreated} AS DATE)";
        $alias = SoftSchema::quoteColumn('digestDate');

        // Add digestDate column if missing
        if (!$schema->getColumn($column)) {
            $this->addColumn(
                $table,
                $column,
                $this->date()->after('type')->null()->defaultValue(null)
            );
        }

        // Populate digestDate from dateCreated where null
        $this->update(
            $table,
            [$column => new Expression($castDateExpr)],
            [$column => null]
        );

        // Dedupe: keep latest ID per (type, digestDate)
        $rows = DB::table(SoftSchema::softName($table))
            ->select([
                'id',
                'type',
                new Expression("{$castDateExpr} AS {$alias}"),
            ])
            ->orderByDesc('id')
            ->get()->map(static fn (object $row): array => (array) $row)->all()
        ;

        $seen = [];
        foreach ($rows as $row) {
            if (!isset($row['digestDate'])) {
                Log::warning('Skipping row with missing digestDate', ['id' => $row['id']]);

                continue;
            }

            $key = $row['type'].'|'.$row['digestDate'];

            // Remove duplicates
            if (isset($seen[$key])) {
                $this->delete($table, ['id' => $row['id']]);
            } else {
                $seen[$key] = true;
            }
        }

        // Make digestDate NOT NULL
        $this->alterColumn($table, $column, $this->date()->notNull());

        // Add unique index if missing
        $existingIndexes = SoftSchema::indexes($table);
        $indexNames = array_column($existingIndexes, 'name');

        if (!\in_array($indexName, $indexNames, true)) {
            $this->createIndex(
                $indexName,
                $table,
                ['type', $column],
                true // unique
            );
        }

        return true;
    }

    public function safeDown(): bool
    {
        $column = 'digestDate';
        $table = '{{%freeform_notification_log}}';
        $indexName = 'freeform_notification_log_type_digestDate_unique_idx';

        $schema = $this->db->getTableSchema($table);
        if (!$schema) {
            return true;
        }

        // Drop unique index
        $existingIndexes = SoftSchema::indexes($table);
        $indexNames = array_column($existingIndexes, 'name');

        if (\in_array($indexName, $indexNames, true)) {
            $this->dropIndex($indexName, $table);
        }

        // Drop digestDate column if it exists
        if ($schema->getColumn($column)) {
            $this->dropColumn($table, $column);
        }

        return true;
    }
}
