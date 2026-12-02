<?php

namespace Solspace\Freeform\Library\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Library\Migrations\ForeignKey;
use Solspace\Freeform\migrations\Install;

/**
 * Inspects Freeform constraints without modifying customer data.
 */
class ForeignKeyRepair
{
    public function getDefinitions(): array
    {
        $definitions = (new Install())->getForeignKeyDefinitions();
        $pattern = '/^'.preg_quote(SoftSchema::tablePrefix(), '/').'freeform_submissions_.*_\d+$/D';

        // Inspect physical tables, including tables whose forms have since been deleted.
        foreach (Schema::getTableListing(null, false) as $name) {
            if (preg_match($pattern, $name)) {
                $definitions[] = [null, '{{%'.SoftSchema::softName($name).'}}', 'id', '{{%freeform_submissions}}', 'id', ForeignKey::CASCADE, null];
            }
        }

        return $definitions;
    }

    /**
     * @param array{?string, string, array|string, string, array|string, ?string, ?string} $definition
     *
     * @return array{status: string, orphanCount: int, message: string}
     */
    public function inspect(array $definition, bool $checkOrphans = true): array
    {
        [, $table, $columns, $reference, $referenceColumns, $onDelete, $onUpdate] = $definition;
        $columns = (array) $columns;
        $referenceColumns = (array) $referenceColumns;
        $source = SoftSchema::softName($table);
        $target = SoftSchema::softName($reference);

        if (!Schema::hasTable($source) || !Schema::hasTable($target)) {
            return $this->result('blocked', 0, 'A required table is missing. Complete any pending Freeform migrations first.');
        }

        $sourceColumns = SoftSchema::columnNames($source);
        $targetColumns = SoftSchema::columnNames($target);
        foreach ($columns as $index => $column) {
            if (!\in_array($column, $sourceColumns, true) || !\in_array($referenceColumns[$index], $targetColumns, true)) {
                return $this->result('blocked', 0, 'A required column is missing. Complete any pending Freeform migrations first.');
            }
        }

        // Diagnostics checks schema metadata only; row scans remain opt-in via the CLI.
        $orphans = $checkOrphans ? $this->countOrphans($table, $columns, $reference, $referenceColumns) : 0;
        $conflicts = [];
        $expectedForeign = SoftSchema::rawName($reference);
        $expectedSchema = $this->expectedForeignSchema();
        foreach (SoftSchema::foreignKeys($source) as $key) {
            if ($key['columns'] !== $columns) {
                continue;
            }

            $foreignTable = SoftSchema::rawName($key['foreign_table']);
            $foreignSchema = $key['foreign_schema'] ?? null;
            $schemaMatches = null === $foreignSchema || null === $expectedSchema || $foreignSchema === $expectedSchema;
            if (
                $schemaMatches
                && $foreignTable === $expectedForeign
                && $key['foreign_columns'] === $referenceColumns
                && $this->matchesAction($onDelete, $key['on_delete'])
                && $this->matchesUpdateAction($definition, $key['on_update'])
            ) {
                return $this->result(
                    $orphans ? 'blocked' : 'ok',
                    $orphans,
                    $orphans ? 'An existing key has orphaned rows. Review the data before proceeding.' : 'Expected relationship exists.'
                );
            }

            $conflicts[] = ($key['name'] ?? '').': '.($key['foreign_schema'] ? $key['foreign_schema'].'.' : '').$key['foreign_table']
                .' ('.implode(', ', $key['foreign_columns']).'), ON DELETE '.($key['on_delete'] ?? 'NO ACTION').', ON UPDATE '.($key['on_update'] ?? 'NO ACTION');
        }

        if ($conflicts) {
            return $this->result('conflict', $orphans, 'An existing key differs from the expected relationship (ON DELETE '.($onDelete ?? 'any').', ON UPDATE '.($onUpdate ?? 'any').'). Existing: '.implode('; ', $conflicts).'. Review it manually.') + [
                'messageTemplate' => 'An existing key differs from the expected relationship (ON DELETE {onDelete}, ON UPDATE {onUpdate}). Existing: {existing}. Review it manually.',
                'messageParams' => ['onDelete' => $onDelete ?? 'any', 'onUpdate' => $onUpdate ?? 'any', 'existing' => implode('; ', $conflicts)],
            ];
        }

        if ($orphans) {
            return $this->result('blocked', $orphans, 'The key is missing and orphaned rows prevent restoration. Review the data before proceeding.');
        }

        return $this->result('missing', 0, $checkOrphans ? 'The missing key can be restored.' : 'The key is missing. Run the console utility to check for orphaned rows before restoring it.');
    }

    /**
     * Restores only a missing constraint, rechecking it immediately before writing.
     */
    public function restore(array $definition): void
    {
        $result = $this->inspect($definition);
        if ('ok' === $result['status']) {
            return;
        }

        if ('missing' !== $result['status']) {
            throw new \RuntimeException($result['message']);
        }

        [, $table, $columns, $reference, $referenceColumns, $onDelete, $onUpdate] = $definition;
        $columns = (array) $columns;
        $referenceColumns = (array) $referenceColumns;
        // Stable, prefix-aware names fit both PostgreSQL and MySQL identifier limits.
        $name = 'fk_ff_repair_'.substr(hash('sha256', SoftSchema::rawName($table).serialize([$columns, $reference, $referenceColumns])), 0, 24);
        $source = SoftSchema::softName($table);
        $target = SoftSchema::softName($reference);
        Schema::table($source, static function ($blueprint) use ($name, $columns, $target, $referenceColumns, $onDelete, $onUpdate) {
            $foreign = $blueprint->foreign($columns, $name)->references($referenceColumns)->on($target);
            if (null !== $onDelete) {
                $foreign->onDelete($onDelete);
            }
            if (null !== $onUpdate) {
                $foreign->onUpdate($onUpdate);
            }
        });
    }

    private function countOrphans(string $table, array $columns, string $reference, array $referenceColumns): int
    {
        $conditions = [];
        $join = [];
        foreach ($columns as $index => $column) {
            $source = 'ff_child.'.SoftSchema::quoteColumn($column);
            $target = 'ff_parent.'.SoftSchema::quoteColumn($referenceColumns[$index]);
            // Nullable references are valid; for a composite FK, any NULL exempts the row.
            $conditions[] = $source.' IS NOT NULL';
            $join[] = $target.' = '.$source;
        }

        $conditions[] = 'NOT EXISTS (SELECT 1 FROM '.SoftSchema::quoteTable($reference)
            .' ff_parent WHERE '.implode(' AND ', $join).')';
        $sql = 'SELECT COUNT(*) AS aggregate FROM '.SoftSchema::quoteTable($table)
            .' ff_child WHERE '.implode(' AND ', $conditions);

        return (int) (DB::selectOne($sql)->aggregate ?? 0);
    }

    private function matchesAction(?string $expected, ?string $actual): bool
    {
        // Install definitions which omit an action allow the database/historical migration default.
        return null === $expected || strtoupper($expected) === strtoupper($actual ?? 'NO ACTION');
    }

    private function matchesUpdateAction(array $definition, ?string $actual): bool
    {
        if ($this->matchesAction($definition[6], $actual)) {
            return true;
        }

        // These six upgrade migrations specified only ON DELETE CASCADE. Fresh
        // installs also specify ON UPDATE CASCADE; both shipped variants are valid.
        $historical = [
            '{{%freeform_rules_integrations}}' => ['id' => '{{%freeform_rules}}', 'integrationId' => '{{%freeform_forms_integrations}}'],
            '{{%freeform_rules_submit_form}}' => ['id' => '{{%freeform_rules}}', 'formId' => '{{%freeform_forms}}'],
            '{{%freeform_rules_buttons}}' => ['id' => '{{%freeform_rules}}', 'pageId' => '{{%freeform_forms_pages}}'],
        ];
        $columns = (array) $definition[2];

        return 'CASCADE' === $definition[6]
            && 1 === \count($columns)
            && ($historical[$definition[1]][$columns[0]] ?? null) === $definition[3]
            && ['id'] === (array) $definition[4]
            && \in_array(strtoupper($actual ?? 'NO ACTION'), ['NO ACTION', 'RESTRICT'], true);
    }

    private function expectedForeignSchema(): ?string
    {
        $connection = Schema::getConnection();

        return match ($connection->getDriverName()) {
            'pgsql' => trim(explode(',', (string) ($connection->getConfig('search_path') ?? $connection->getConfig('schema') ?? 'public'))[0]) ?: 'public',
            'mysql', 'mariadb' => $connection->getDatabaseName() ?: null,
            'sqlite' => 'main',
            default => null,
        };
    }

    private function result(string $status, int $orphans, string $message): array
    {
        return ['status' => $status, 'orphanCount' => $orphans, 'message' => $message];
    }
}
