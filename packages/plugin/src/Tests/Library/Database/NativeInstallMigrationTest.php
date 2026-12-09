<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\DatabaseIntegrity;
use Solspace\Freeform\Library\Database\ForeignKeyRepair;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Migrations\ColumnDefinition;
use Solspace\Freeform\Library\Migrations\StreamlinedInstallMigration;
use Solspace\Freeform\migrations\Install;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(StreamlinedInstallMigration::class)]
#[CoversClass(ColumnDefinition::class)]
class NativeInstallMigrationTest extends TestCase
{
    use UsesCraft6Container;

    public function testInstallMigrationBuildsSchemaAndPassesIntegrityWithoutYii(): void
    {
        foreach (['users', 'sites', 'assets'] as $coreTable) {
            if (!Schema::hasTable($coreTable)) {
                Schema::create($coreTable, static function (Blueprint $table): void {
                    $table->integer('id', true);
                });
            }
        }

        $install = new Install();
        $definitions = $install->getTableDefinitions();
        self::assertNotEmpty($definitions);

        $byTable = array_column($definitions, null, 'table');
        $formHandleIndexes = array_values(array_filter(
            $byTable['{{%freeform_forms}}']['indexes'] ?? [],
            static fn (array $idx): bool => ['handle'] === $idx['columns'] && $idx['unique']
        ));
        self::assertCount(1, $formHandleIndexes);

        self::assertTrue($install->up());
        self::assertTrue(Schema::hasTable(SoftSchema::softName('{{%freeform_forms}}')));
        self::assertTrue(Schema::hasTable(SoftSchema::softName('{{%freeform_submissions}}')));
        self::assertTrue(Schema::hasTable(SoftSchema::softName('{{%freeform_activity}}')));

        $issues = (new DatabaseIntegrity())->inspect();
        self::assertSame([], $issues);

        $fkRepair = new ForeignKeyRepair();
        self::assertNotEmpty($fkRepair->getDefinitions());

        self::assertTrue($install->down());
        self::assertFalse(Schema::hasTable(SoftSchema::softName('{{%freeform_forms}}')));
    }
}
