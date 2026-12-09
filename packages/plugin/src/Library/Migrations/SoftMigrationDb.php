<?php

namespace Solspace\Freeform\Library\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Library\Database\SoftSchema;

class SoftMigrationDb
{
    public function tableExists(string $table): bool
    {
        return Schema::hasTable(SoftSchema::softName($table));
    }

    public function columnExists(string $table, string $column): bool
    {
        $soft = SoftSchema::softName($table);

        return Schema::hasTable($soft) && Schema::hasColumn($soft, $column);
    }

    public function getDriverName(): string
    {
        return Schema::getConnection()->getDriverName();
    }

    public function getIsMysql(): bool
    {
        return \in_array($this->getDriverName(), ['mysql', 'mariadb'], true);
    }

    public function getTransaction(): ?object
    {
        return DB::transactionLevel() > 0 ? DB::connection() : null;
    }

    public function rollBackIfActive(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    public function getTableSchema(string $table, bool $refresh = false): ?SoftTableSchema
    {
        unset($refresh);

        $soft = SoftSchema::softName($table);
        if (!Schema::hasTable($soft)) {
            return null;
        }

        $columns = [];
        foreach (Schema::getColumns($soft) as $column) {
            $name = (string) ($column['name'] ?? '');
            if ('' === $name) {
                continue;
            }

            $columns[$name] = new SoftColumnSchema(
                name: $name,
                dbType: (string) ($column['type'] ?? $column['type_name'] ?? ''),
                typeName: (string) ($column['type_name'] ?? ''),
                nullable: (bool) ($column['nullable'] ?? true),
                defaultValue: $column['default'] ?? null,
            );
        }

        return new SoftTableSchema(SoftSchema::rawName($table), $columns);
    }
}
