<?php

namespace Solspace\Freeform\Library\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Explicit scans of related records and unprotected unique values.
 *
 * Illuminate Schema/DB.
 */
class IntegrityScan
{
    public function getTasks(): array
    {
        $relationships = [];
        foreach ((new ForeignKeyRepair())->getDefinitions() as $definition) {
            $relationships[SoftSchema::rawName($definition[1])][] = $definition;
        }

        $tasks = [];
        foreach ($relationships as $table => $definitions) {
            if ($table === SoftSchema::rawName('{{%freeform_submissions}}')) {
                // The dedicated submission scan reports these separately.
                continue;
            }
            $soft = SoftSchema::softName($table);
            $error = null;
            $primary = null;
            if (!Schema::hasTable($soft)) {
                $error = 'A required table or its id primary key is missing; this table could not be scanned.';
            } else {
                foreach (SoftSchema::indexes($soft) as $index) {
                    if ($index['primary']) {
                        $primary = $index['columns'];

                        break;
                    }
                }
                if (['id'] !== $primary) {
                    $error = 'A required table or its id primary key is missing; this table could not be scanned.';
                }
            }
            foreach ($definitions as $definition) {
                $targetSoft = SoftSchema::softName($definition[3]);
                $sourceOk = Schema::hasTable($soft);
                $targetOk = Schema::hasTable($targetSoft);
                if (
                    !$sourceOk
                    || !$targetOk
                    || ($sourceOk && array_diff((array) $definition[2], SoftSchema::columnNames($soft)))
                    || ($targetOk && array_diff((array) $definition[4], SoftSchema::columnNames($targetSoft)))
                ) {
                    $error = 'A required table or column is missing; this table could not be scanned.';
                }
                if (SoftSchema::rawName($definition[3]) === SoftSchema::rawName('{{%freeform_submissions}}')) {
                    if (
                        !$targetOk
                        || !\in_array('formId', SoftSchema::columnNames($targetSoft), true)
                        || !Schema::hasTable('elements')
                        || !\in_array('id', SoftSchema::columnNames('elements'), true)
                        || !Schema::hasTable('freeform_forms')
                        || !\in_array('id', SoftSchema::columnNames('freeform_forms'), true)
                    ) {
                        $error = 'A required submission parent table or column is missing; this table could not be scanned.';
                    }
                }
            }
            $tasks[] = ['type' => 'orphans', 'table' => $table, 'definitions' => $definitions, 'error' => $error];
        }

        $integrity = new DatabaseIntegrity();
        foreach ($integrity->getDefinitions() as $definition) {
            $soft = SoftSchema::softName($definition['table']);
            if (!Schema::hasTable($soft)) {
                continue;
            }
            $columns = SoftSchema::columnNames($soft);
            foreach ($definition['indexes'] as $index) {
                if (!$index['unique'] || array_diff($index['columns'], $columns) || $integrity->hasIndex($definition['table'], $index)) {
                    continue;
                }
                $tasks[] = ['type' => 'duplicates', 'table' => $definition['table'], 'columns' => $index['columns'], 'error' => null];
            }
        }

        return $tasks;
    }

    /**
     * Orphans are counted once per table. Duplicate counts include all rows in
     * duplicate groups and are per missing constraint, with nullable values exempt.
     */
    public function scanTask(array $task, int $cursor = 0, ?int $maxId = null): array
    {
        if ($cursor < 0 || (null !== $maxId && $maxId < 0)) {
            throw new \InvalidArgumentException('Scan cursors must be non-negative.');
        }
        if ($task['error']) {
            return ['cursor' => $cursor, 'maxId' => $maxId, 'scanned' => 0, 'affected' => 0, 'complete' => true, 'error' => $task['error']];
        }

        $table = SoftSchema::quoteTable($task['table']);
        if ('duplicates' === $task['type']) {
            $columns = array_map(static fn ($column) => SoftSchema::quoteColumn($column), $task['columns']);
            $conditions = array_map(static fn ($column) => $column.' IS NOT NULL', $columns);
            $sql = 'SELECT COALESCE(SUM(ff_count), 0) AS aggregate FROM (SELECT COUNT(*) AS ff_count FROM '.$table
                .' WHERE '.implode(' AND ', $conditions).' GROUP BY '.implode(', ', $columns).' HAVING COUNT(*) > 1) ff_duplicates';

            return ['cursor' => 0, 'maxId' => null, 'scanned' => 0, 'affected' => (int) (DB::selectOne($sql)->aggregate ?? 0), 'complete' => true, 'error' => null];
        }

        $maxId ??= (int) (DB::selectOne('SELECT MAX('.SoftSchema::quoteColumn('id').') AS aggregate FROM '.$table)->aggregate ?? 0);
        $ids = array_map(
            static fn ($row) => (int) $row->id,
            DB::select(
                'SELECT '.SoftSchema::quoteColumn('id').' AS id FROM '.$table.' WHERE '.SoftSchema::quoteColumn('id').' > ? AND '.SoftSchema::quoteColumn('id').' <= ? ORDER BY '.SoftSchema::quoteColumn('id').' LIMIT 1000',
                [$cursor, $maxId]
            )
        );
        $nextCursor = $ids ? (int) end($ids) : $cursor;
        $count = 0;
        if ($ids) {
            $conditions = [];
            foreach ($task['definitions'] as $definition) {
                [, , $columns, $reference, $referenceColumns] = $definition;
                $present = $joins = [];
                foreach ((array) $columns as $index => $column) {
                    $child = 'ff_child.'.SoftSchema::quoteColumn($column);
                    $parent = 'ff_parent.'.SoftSchema::quoteColumn(((array) $referenceColumns)[$index]);
                    $present[] = $child.' IS NOT NULL';
                    $joins[] = $child.' = '.$parent;
                }
                $from = SoftSchema::quoteTable($reference).' ff_parent';
                if (SoftSchema::rawName($reference) === SoftSchema::rawName('{{%freeform_submissions}}')) {
                    // Retained child data also matters when its immediate submission
                    // still exists but the Craft element or form has been purged.
                    $from .= ' INNER JOIN '.SoftSchema::quoteTable('elements').' ff_element ON '.SoftSchema::quoteAliasColumn('ff_element', 'id').' = '.SoftSchema::quoteAliasColumn('ff_parent', 'id')
                        .' INNER JOIN '.SoftSchema::quoteTable('freeform_forms').' ff_form ON '.SoftSchema::quoteAliasColumn('ff_form', 'id').' = '.SoftSchema::quoteAliasColumn('ff_parent', 'formId');
                }
                $conditions[] = '('.implode(' AND ', $present).' AND NOT EXISTS (SELECT 1 FROM '.$from.' WHERE '.implode(' AND ', $joins).'))';
            }
            $sql = 'SELECT COUNT(*) AS aggregate FROM '.$table.' ff_child WHERE '.SoftSchema::quoteAliasColumn('ff_child', 'id').' > ? AND '.SoftSchema::quoteAliasColumn('ff_child', 'id').' <= ? AND ('.implode(' OR ', $conditions).')';
            $count = (int) (DB::selectOne($sql, [$cursor, $nextCursor])->aggregate ?? 0);
        }

        return ['cursor' => $nextCursor, 'maxId' => $maxId, 'scanned' => \count($ids), 'affected' => $count, 'complete' => \count($ids) < 1000 || $nextCursor >= $maxId, 'error' => null];
    }
}
