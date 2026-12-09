<?php

namespace Solspace\Freeform\Library\Migrations;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Solspace\Freeform\Library\Database\SoftSchema;

trait HasSchemaHelpers
{
    public ?object $db = null;

    public function __construct(array $config = [])
    {
        parent::__construct();

        $this->db = $config['db'] ?? new SoftMigrationDb();
    }

    public function safeUp(): bool
    {
        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }

    public function primaryKey(?int $length = null): ColumnDefinition
    {
        return new ColumnDefinition('primaryKey', $length);
    }

    public function string(?int $length = null): ColumnDefinition
    {
        return new ColumnDefinition('string', $length);
    }

    public function char(?int $length = null): ColumnDefinition
    {
        return new ColumnDefinition('char', $length);
    }

    public function text(): ColumnDefinition
    {
        return new ColumnDefinition('text');
    }

    public function mediumText(): ColumnDefinition
    {
        return new ColumnDefinition('mediumText');
    }

    public function longText(): ColumnDefinition
    {
        return new ColumnDefinition('longText');
    }

    public function integer(?int $length = null): ColumnDefinition
    {
        return new ColumnDefinition('integer', $length);
    }

    public function smallInteger(?int $length = null): ColumnDefinition
    {
        return new ColumnDefinition('smallInteger', $length);
    }

    public function bigInteger(?int $length = null): ColumnDefinition
    {
        return new ColumnDefinition('bigInteger', $length);
    }

    public function float(?int $precision = null): ColumnDefinition
    {
        return new ColumnDefinition('float', $precision);
    }

    public function decimal(?int $precision = null, ?int $scale = null): ColumnDefinition
    {
        return new ColumnDefinition('decimal', $precision, $scale);
    }

    public function boolean(): ColumnDefinition
    {
        return new ColumnDefinition('boolean');
    }

    public function dateTime(?int $precision = null): ColumnDefinition
    {
        return new ColumnDefinition('dateTime', $precision);
    }

    public function date(): ColumnDefinition
    {
        return new ColumnDefinition('date');
    }

    public function json(): ColumnDefinition
    {
        return new ColumnDefinition('json');
    }

    public function uid(): ColumnDefinition
    {
        return new ColumnDefinition('uid');
    }

    public function createTable(string $table, array $columns, ?string $options = null): void
    {
        unset($options);

        Schema::create(SoftSchema::softName($table), static function (Blueprint $blueprint) use ($columns): void {
            foreach ($columns as $name => $definition) {
                if ($definition instanceof ColumnDefinition) {
                    $definition->applyToBlueprint($blueprint, (string) $name);
                }
            }
        });
    }

    public function dropTable(string $table): void
    {
        Schema::dropIfExists(SoftSchema::softName($table));
    }

    public function renameTable(string $from, string $to): void
    {
        Schema::rename(SoftSchema::softName($from), SoftSchema::softName($to));
    }

    public function renameColumn(string $table, string $from, string $to): void
    {
        Schema::table(SoftSchema::softName($table), static function (Blueprint $blueprint) use ($from, $to): void {
            $blueprint->renameColumn($from, $to);
        });
    }

    public function addColumn(string $table, string $column, ColumnDefinition|string $type): void
    {
        Schema::table(SoftSchema::softName($table), static function (Blueprint $blueprint) use ($column, $type): void {
            if ($type instanceof ColumnDefinition) {
                $type->applyToBlueprint($blueprint, $column);
            }
        });
    }

    public function dropColumn(string $table, string $column): void
    {
        Schema::table(SoftSchema::softName($table), static function (Blueprint $blueprint) use ($column): void {
            $blueprint->dropColumn($column);
        });
    }

    public function alterColumn(string $table, string $column, ColumnDefinition|string $type): void
    {
        Schema::table(SoftSchema::softName($table), static function (Blueprint $blueprint) use ($column, $type): void {
            if ($type instanceof ColumnDefinition) {
                $type->applyToBlueprint($blueprint, $column, change: true);
            }
        });
    }

    public function createIndex(?string $name, string $table, array|string $columns, bool $unique = false): void
    {
        $cols = (array) $columns;
        $indexName = null !== $name && '' !== $name ? $this->fitIdentifier($name) : null;

        Schema::table(SoftSchema::softName($table), static function (Blueprint $blueprint) use ($cols, $unique, $indexName): void {
            if ($unique) {
                $blueprint->unique($cols, $indexName);
            } else {
                $blueprint->index($cols, $indexName);
            }
        });
    }

    public function dropIndex(string $name, string $table): void
    {
        $soft = SoftSchema::softName($table);
        $raw = SoftSchema::rawName($table);
        $target = $name;

        foreach (SoftSchema::indexes($table) as $actual) {
            $actualName = $actual['name'];
            if (
                $actualName === $name
                || $actualName === $soft.'_'.$name
                || $actualName === $raw.'_'.$name
                || str_ends_with($actualName, '_'.$name)
            ) {
                $target = $actualName;

                break;
            }
        }

        if ('pgsql' === DB::getDriverName() && DB::query()->fromRaw('pg_catalog.pg_constraint')
            ->whereRaw('conrelid = to_regclass(?)', [SoftSchema::quoteTable($table)])
            ->where('conname', $target)
            ->where('contype', 'u')
            ->exists()
        ) {
            DB::statement(\sprintf(
                'ALTER TABLE %s DROP CONSTRAINT %s',
                SoftSchema::quoteTable($table),
                SoftSchema::quoteColumn($target),
            ));

            return;
        }

        Schema::table($soft, static function (Blueprint $blueprint) use ($target): void {
            $blueprint->dropIndex($target);
        });
    }

    public function createIndexIfMissing(string $table, array $columns, bool $unique = false): void
    {
        foreach (SoftSchema::indexes($table) as $actual) {
            if ($unique && !$actual['unique']) {
                continue;
            }
            if (\array_slice($actual['columns'], 0, \count($columns)) === $columns) {
                return;
            }
        }

        $name = SoftSchema::softName($table).'_'.implode('_', $columns).($unique ? '_unq' : '').'_idx';
        $this->createIndex($name, $table, $columns, $unique);
    }

    public function dropIndexIfExists(string $table, array|string $columns, ?bool $unique = null): void
    {
        foreach (SoftSchema::indexes($table) as $actual) {
            if ($actual['columns'] === (array) $columns && !$actual['primary'] && (null === $unique || $actual['unique'] === $unique)) {
                $this->dropIndex($actual['name'], $table);

                return;
            }
        }
    }

    public function addForeignKey(
        ?string $name,
        string $table,
        array|string $columns,
        string $refTable,
        array|string $refColumns,
        ?string $delete = null,
        ?string $update = null,
    ): void {
        $cols = (array) $columns;
        $refCols = (array) $refColumns;
        $soft = SoftSchema::softName($table);
        $refSoft = SoftSchema::softName($refTable);
        $fkName = null !== $name && '' !== $name ? $this->fitIdentifier($name) : null;

        Schema::table($soft, static function (Blueprint $blueprint) use ($cols, $refCols, $refSoft, $delete, $update, $fkName): void {
            $fk = $blueprint->foreign($cols, $fkName)->references($refCols)->on($refSoft);
            if (null !== $delete) {
                $fk->onDelete(strtolower($delete));
            }
            if (null !== $update) {
                $fk->onUpdate(strtolower($update));
            }
        });
    }

    public function dropForeignKey(string $name, string $table): void
    {
        $soft = SoftSchema::softName($table);
        $raw = SoftSchema::rawName($table);
        $target = $name;

        foreach (SoftSchema::foreignKeys($table) as $actual) {
            $actualName = (string) ($actual['name'] ?? '');
            if (
                '' !== $actualName
                && (
                    $actualName === $name
                    || $actualName === $soft.'_'.$name
                    || $actualName === $raw.'_'.$name
                    || str_ends_with($actualName, '_'.$name)
                )
            ) {
                $target = $actualName;

                break;
            }
        }

        Schema::table($soft, static function (Blueprint $blueprint) use ($target): void {
            $blueprint->dropForeign($target);
        });
    }

    public function dropForeignKeyIfExists(string $table, array|string $columns): void
    {
        foreach (SoftSchema::foreignKeys($table) as $foreignKey) {
            if ($foreignKey['columns'] === (array) $columns && $foreignKey['name']) {
                $this->dropForeignKey($foreignKey['name'], $table);
            }
        }
    }

    public function dropAllForeignKeysToTable(string $table): void
    {
        $target = SoftSchema::rawName($table);
        $prefix = SoftSchema::tablePrefix();
        foreach (SoftSchema::tableNames() as $source) {
            if (!str_starts_with($source, $prefix)) {
                continue;
            }

            foreach (SoftSchema::foreignKeys($source) as $foreignKey) {
                if ($foreignKey['foreign_table'] === $target && $foreignKey['name']) {
                    $this->dropForeignKey($foreignKey['name'], $source);
                }
            }
        }
    }

    public function insert(string $table, array $columns, bool $includeAuditColumns = true): void
    {
        $soft = SoftSchema::softName($table);
        if ($includeAuditColumns) {
            $now = gmdate('Y-m-d H:i:s');
            $tableColumns = SoftSchema::columnNames($soft);
            if (!\array_key_exists('dateCreated', $columns) && \in_array('dateCreated', $tableColumns, true)) {
                $columns['dateCreated'] = $now;
            }
            if (!\array_key_exists('dateUpdated', $columns) && \in_array('dateUpdated', $tableColumns, true)) {
                $columns['dateUpdated'] = $now;
            }
            if (!\array_key_exists('uid', $columns) && \in_array('uid', $tableColumns, true)) {
                $columns['uid'] = Str::uuid()->toString();
            }
        }

        DB::table($soft)->insert($columns);
    }

    public function update(string $table, array $columns, array|string $condition = '', array $params = [], bool $updateTimestamp = true): void
    {
        $soft = SoftSchema::softName($table);
        if ($updateTimestamp && !\array_key_exists('dateUpdated', $columns)) {
            $tableColumns = SoftSchema::columnNames($soft);
            if (\in_array('dateUpdated', $tableColumns, true)) {
                $columns['dateUpdated'] = gmdate('Y-m-d H:i:s');
            }
        }

        $query = DB::table($soft);
        $this->applyCondition($query, $condition, $params);
        $query->update($columns);
    }

    public function delete(string $table, array|string $condition = '', array $params = []): void
    {
        $query = DB::table(SoftSchema::softName($table));
        $this->applyCondition($query, $condition, $params);
        $query->delete();
    }

    protected function afterUp(): void {}

    protected function afterDown(): void {}

    private function applyCondition(Builder $query, array|string $condition, array $params = []): void
    {
        if ('' === $condition || [] === $condition) {
            return;
        }

        if (\is_string($condition)) {
            $query->whereRaw($condition, $params);

            return;
        }

        foreach ($condition as $column => $value) {
            if (\is_array($value)) {
                $query->whereIn((string) $column, $value);
            } elseif (null === $value) {
                $query->whereNull((string) $column);
            } else {
                $query->where((string) $column, $value);
            }
        }
    }

    private function fitIdentifier(string $name): string
    {
        if (\strlen($name) <= 64) {
            return $name;
        }

        return substr($name, 0, 55).'_'.substr(md5($name), 0, 8);
    }
}
