<?php

namespace Solspace\Freeform\Tests\Migrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Migrations\ColumnDefinition;
use Solspace\Freeform\Library\Migrations\SoftColumnSchema;
use Solspace\Freeform\Library\Migrations\SoftMigrationDb;
use Solspace\Freeform\Library\Migrations\SoftTableSchema;
use Solspace\Freeform\migrations\m261022_055826_FixLegacyStatusColorColumn;

#[CoversClass(m261022_055826_FixLegacyStatusColorColumn::class)]
class FixLegacyStatusColorColumnTest extends TestCase
{
    public function testNonMysqlDatabasesAreNotInspectedOrAltered(): void
    {
        $migration = $this->migration(null, false);
        $migration->expects($this->never())->method('alterColumn');

        $this->assertTrue($migration->safeUp());
    }

    public function testMissingTableIsLeftAlone(): void
    {
        $migration = $this->migration(null);
        $migration->expects($this->never())->method('alterColumn');

        $this->assertTrue($migration->safeUp());
    }

    public function testMissingColorColumnIsLeftAlone(): void
    {
        $migration = $this->migration(new SoftTableSchema('freeform_statuses'));
        $migration->expects($this->never())->method('alterColumn');

        $this->assertTrue($migration->safeUp());
    }

    #[DataProvider('unaffectedTypes')]
    public function testExistingTextColumnsAreNotAltered(string $dbType): void
    {
        $migration = $this->migration($this->table($dbType));
        $migration->expects($this->never())->method('alterColumn');

        $this->assertTrue($migration->safeUp());
    }

    public static function unaffectedTypes(): array
    {
        return [['varchar(30)'], ['varchar(255)'], ['text']];
    }

    public function testLegacyEnumIsConvertedToTheInstallSchema(): void
    {
        $migration = $this->migration($this->table("enum('green','grey','light','turquoise')"));
        $migration->expects($this->once())->method('alterColumn')->with(
            '{{%freeform_statuses}}',
            'color',
            $this->callback(static fn (ColumnDefinition $column): bool => 'string(30)' === (string) $column),
        );

        $this->assertTrue($migration->safeUp());
    }

    #[DataProvider('unsafeEnumLabels')]
    public function testUnexpectedEnumLabelsCannotBeTruncated(string $dbType): void
    {
        $migration = $this->migration($this->table($dbType));
        $migration->expects($this->never())->method('alterColumn');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot safely convert');

        $migration->safeUp();
    }

    public static function unsafeEnumLabels(): array
    {
        return [['enum()'], ['enum(\''.str_repeat('a', 31).'\')']];
    }

    public function testAlterFailureIsNotReportedAsSuccess(): void
    {
        $migration = $this->migration($this->table("enum('green')"));
        $migration->expects($this->once())->method('alterColumn')->willThrowException(new \RuntimeException('ALTER denied'));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ALTER denied');

        $migration->safeUp();
    }

    private function migration(?SoftTableSchema $table, bool $mysql = true): m261022_055826_FixLegacyStatusColorColumn
    {
        $db = $this->createMock(SoftMigrationDb::class);
        $db->method('getIsMysql')->willReturn($mysql);
        $db->expects($mysql ? $this->once() : $this->never())->method('getTableSchema')->with('{{%freeform_statuses}}', true)->willReturn($table);

        return $this->getMockBuilder(m261022_055826_FixLegacyStatusColorColumn::class)
            ->setConstructorArgs([['db' => $db]])
            ->onlyMethods(['alterColumn'])
            ->getMock()
        ;
    }

    private function table(string $dbType): SoftTableSchema
    {
        return new SoftTableSchema('freeform_statuses', [
            'color' => new SoftColumnSchema(name: 'color', dbType: $dbType),
        ]);
    }
}
