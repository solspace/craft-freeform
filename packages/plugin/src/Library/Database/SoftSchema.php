<?php

namespace Solspace\Freeform\Library\Database;

use Illuminate\Support\Facades\Schema;

/**
 * Yii `{{%table}}` / prefixed names → Illuminate Schema/DB identifiers.
 */
final class SoftSchema
{
    public static function softName(string $table): string
    {
        $name = str_replace(['{{%', '}}'], ['', ''], $table);
        $prefix = Schema::getConnection()->getTablePrefix();
        if ('' !== $prefix && str_starts_with($name, $prefix)) {
            return substr($name, \strlen($prefix));
        }

        return $name;
    }

    public static function rawName(string $table): string
    {
        return Schema::getConnection()->getTablePrefix().self::softName($table);
    }

    public static function quoteTable(string $table): string
    {
        return Schema::getConnection()->getQueryGrammar()->wrapTable(self::softName($table));
    }

    public static function quoteColumn(string $column): string
    {
        return Schema::getConnection()->getQueryGrammar()->wrap($column);
    }

    public static function quoteAliasColumn(string $alias, string $column): string
    {
        $grammar = Schema::getConnection()->getQueryGrammar();

        return $grammar->wrap($alias).'.'.$grammar->wrap($column);
    }

    /**
     * @return list<string> Physical table names in the connection's default schema.
     */
    public static function tableNames(): array
    {
        return Schema::getTableListing(Schema::getCurrentSchemaName(), false);
    }

    public static function tablePrefix(): string
    {
        return Schema::getConnection()->getTablePrefix();
    }

    /**
     * @return list<string>
     */
    public static function columnNames(string $table): array
    {
        return Schema::getColumnListing(self::softName($table));
    }

    /**
     * @return list<array{name: string, columns: list<string>, type: string, unique: bool, primary: bool}>
     */
    public static function indexes(string $table): array
    {
        return Schema::getIndexes(self::softName($table));
    }

    /**
     * @return list<array{name: null|string, columns: list<string>, foreign_schema: null|string, foreign_table: string, foreign_columns: list<string>, on_update: null|string, on_delete: null|string}>
     */
    public static function foreignKeys(string $table): array
    {
        return Schema::getForeignKeys(self::softName($table));
    }
}
