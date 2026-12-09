<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\DatabaseIntegrity;
use Solspace\Freeform\migrations\Install;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(DatabaseIntegrity::class)]
class DatabaseIntegrityTest extends TestCase
{
    use UsesCraft6Container;

    private const DEFINITION = [
        'table' => '{{%freeform_forms}}',
        'columns' => ['id', 'handle'],
        'indexes' => [['columns' => ['handle'], 'unique' => true, 'primary' => false]],
    ];

    public function testSubmissionTablesInAnotherSchemaAreNotChecked(): void
    {
        DB::statement("ATTACH DATABASE ':memory:' AS other_site");
        DB::statement('CREATE TABLE other_site.freeform_submissions_other_1 (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE freeform_submissions_local_1 (id INTEGER PRIMARY KEY)');

        $tables = array_column((new DatabaseIntegrity())->getDefinitions(), 'table');

        self::assertContains('{{%freeform_submissions_local_1}}', $tables);
        self::assertNotContains('{{%freeform_submissions_other_1}}', $tables);
    }

    public function testMissingTableAndColumnsAreReportedWithoutRowQueries(): void
    {
        $integrity = new DatabaseIntegrity();

        $missing = self::DEFINITION;
        $missing['table'] = '{{%missing}}';
        $issues = $integrity->inspectTable($missing);
        self::assertCount(1, $issues);
        self::assertStringContainsString('required table is missing', $issues[0]['message']);

        Schema::create('freeform_forms', static function (Blueprint $table): void {
            $table->integer('id', true);
        });
        $issues = $integrity->inspectTable(self::DEFINITION);
        self::assertCount(1, $issues);
        self::assertStringContainsString('Required columns are missing: handle', $issues[0]['message']);
    }

    public function testIndexNamesAndUniqueColumnOrderDoNotMatter(): void
    {
        Schema::create('freeform_forms', static function (Blueprint $table): void {
            $table->integer('id');
            $table->string('handle');
            $table->unique(['handle', 'id'], 'old_name');
        });
        $integrity = new DatabaseIntegrity();

        self::assertTrue($integrity->hasIndex('{{%freeform_forms}}', ['columns' => ['id', 'handle'], 'unique' => true, 'primary' => false]));
        self::assertFalse($integrity->hasIndex('{{%freeform_forms}}', ['columns' => ['handle'], 'unique' => true, 'primary' => false]));
        self::assertTrue($integrity->hasIndex('{{%freeform_forms}}', ['columns' => ['handle'], 'unique' => false, 'primary' => false]));
        self::assertFalse($integrity->hasIndex('{{%freeform_forms}}', ['columns' => ['id'], 'unique' => false, 'primary' => false]));
    }

    public function testMissingUniqueConstraintAndPrimaryKeyAreReported(): void
    {
        Schema::create('freeform_forms', static function (Blueprint $table): void {
            $table->integer('id');
            $table->string('handle');
            $table->unique(['id']);
        });
        $integrity = new DatabaseIntegrity();

        $issues = $integrity->inspectTable(self::DEFINITION);
        self::assertStringContainsString('unique constraint is missing', $issues[0]['message']);
        self::assertFalse($integrity->hasIndex('{{%freeform_forms}}', ['columns' => ['id'], 'unique' => true, 'primary' => true]));
    }

    public function testNotificationLogLookupAcceptsItsHistoricalFreshInstallVariantOnly(): void
    {
        Schema::create('freeform_notification_log', static function (Blueprint $table): void {
            $table->integer('id', true);
            $table->string('type')->nullable();
            $table->string('identifier')->nullable();
            $table->string('name')->nullable();
            $table->string('dateCreated')->nullable();
            $table->index(['type', 'identifier', 'name', 'dateCreated']);
        });
        $integrity = new DatabaseIntegrity();

        $expected = ['columns' => ['type', 'identifier', 'name', 'digestDate'], 'unique' => false, 'primary' => false];
        self::assertTrue($integrity->hasIndex('{{%freeform_notification_log}}', $expected));
        self::assertFalse($integrity->hasIndex('{{%other}}', $expected));
        $expected['unique'] = true;
        self::assertFalse($integrity->hasIndex('{{%freeform_notification_log}}', $expected));
    }

    public function testExpectedIndexesRespectLaterUpgradeMigrations(): void
    {
        $definitions = (new Install())->getTableDefinitions();
        $byTable = array_column($definitions, null, 'table');
        $notificationIndexes = $byTable['{{%freeform_notification_templates}}']['indexes'];
        self::assertSame([], array_values(array_filter($notificationIndexes, static fn ($index) => $index['unique'] && !$index['primary'])));
        $idempotency = array_values(array_filter($byTable['{{%freeform_submissions}}']['indexes'], static fn ($index) => ['idempotencyKey', 'formId', 'dateCreated'] === $index['columns']));
        self::assertCount(1, $idempotency);
        self::assertFalse($idempotency[0]['unique']);
        self::assertContains(['columns' => ['type', 'identifier', 'name', 'digestDate'], 'unique' => false, 'primary' => false], $byTable['{{%freeform_notification_log}}']['indexes']);
    }

    public function testPerFormStorageCheckReportsMissingSubmissionTables(): void
    {
        foreach (['users', 'sites', 'assets'] as $coreTable) {
            Schema::create($coreTable, static function (Blueprint $table): void {
                $table->integer('id', true);
            });
        }
        (new Install())->up();

        DB::table('freeform_forms')->insert([
            ['id' => 1, 'type' => 'Standard', 'name' => 'One', 'handle' => 'one', 'spamBlockCount' => 0, 'dateCreated' => '2026-01-01 00:00:00', 'dateUpdated' => '2026-01-01 00:00:00', 'uid' => 'u1'],
            ['id' => 2, 'type' => 'Standard', 'name' => 'Two', 'handle' => 'two', 'spamBlockCount' => 0, 'dateCreated' => '2026-01-01 00:00:00', 'dateUpdated' => '2026-01-01 00:00:00', 'uid' => 'u2'],
        ]);
        Schema::create('freeform_submissions_one_1', static function (Blueprint $table): void {
            $table->integer('id')->primary();
        });

        $issues = (new DatabaseIntegrity())->inspect();
        self::assertNotEmpty($issues);
        $last = end($issues);
        self::assertSame('Form #2', $last['relationship']);
        self::assertStringContainsString('per-form submission table is missing', $last['message']);
    }
}
