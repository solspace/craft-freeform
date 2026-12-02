<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\ForeignKeyRepair;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(ForeignKeyRepair::class)]
class ForeignKeyRepairTest extends TestCase
{
    use UsesCraft6Container;

    private const DEFINITION = [null, '{{%freeform_submissions_contact_1}}', 'id', '{{%freeform_submissions}}', 'id', 'CASCADE', null];

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is required.');
        }

        config(['database.connections.testing.prefix' => 'craft_']);
        DB::purge('testing');
    }

    public function testInspectionDoesNotExecuteWrites(): void
    {
        $repair = $this->fixture();
        $writes = 0;
        DB::listen(static function ($query) use (&$writes): void {
            if (preg_match('/^(ALTER|CREATE|DROP|INSERT|UPDATE|DELETE)\b/i', ltrim($query->sql))) {
                ++$writes;
            }
        });

        $this->assertSame('missing', $repair->inspect(self::DEFINITION)['status']);
        $this->assertSame(0, $writes);
    }

    public function testMetadataInspectionReportsMissingKeysWithoutScanningRows(): void
    {
        [$repair, $queries] = $this->countingFixture([], 7);

        $result = $repair->inspect(self::DEFINITION, checkOrphans: false);
        $this->assertSame('missing', $result['status']);
        $this->assertStringContainsString('check for orphaned rows before restoring', $result['message']);
        $this->assertSame(0, $queries->countQueries);
    }

    public function testMetadataInspectionRecognizesMatchingKeysWithoutScanningRows(): void
    {
        [$repair, $queries] = $this->countingFixture([$this->key()], 7);

        $this->assertSame('ok', $repair->inspect(self::DEFINITION, checkOrphans: false)['status']);
        $this->assertSame(0, $queries->countQueries);
    }

    public function testMetadataInspectionReportsConflictingKeysWithoutScanningRows(): void
    {
        $key = $this->key();
        $key['on_delete'] = 'RESTRICT';
        [$repair, $queries] = $this->countingFixture([$key], 7);

        $this->assertSame('conflict', $repair->inspect(self::DEFINITION, checkOrphans: false)['status']);
        $this->assertSame(0, $queries->countQueries);
    }

    public function testMetadataInspectionReportsMissingTablesWithoutScanningRows(): void
    {
        [$repair, $queries] = $this->countingFixture([], 0, targetExists: false);

        $this->assertSame('blocked', $repair->inspect(self::DEFINITION, checkOrphans: false)['status']);
        $this->assertSame(0, $queries->countQueries);
    }

    public function testExistingKeysAreRecognizedByRelationshipRatherThanName(): void
    {
        $state = new \stdClass();
        $repair = $this->fixture([$this->key()], state: $state);

        $this->assertSame('ok', $repair->inspect(self::DEFINITION)['status']);
        $repair->restore(self::DEFINITION);
        $this->assertSame(0, $state->tableAlterCalls);
    }

    public function testDifferentCascadeActionIsReportedAndNeverReplaced(): void
    {
        $key = $this->key();
        $key['on_delete'] = 'RESTRICT';
        $state = new \stdClass();
        $repair = $this->fixture([$key], state: $state);

        $this->assertSame('conflict', $repair->inspect(self::DEFINITION)['status']);

        try {
            $repair->restore(self::DEFINITION);
            $this->fail('Expected conflict exception.');
        } catch (\RuntimeException) {
            $this->assertSame(0, $state->tableAlterCalls);
        }
    }

    public function testDifferentReferencedTableIsReported(): void
    {
        $key = $this->key();
        $key['foreign_table'] = 'craft_elements';
        $repair = $this->fixture([$key]);

        $this->assertSame('conflict', $repair->inspect(self::DEFINITION)['status']);
    }

    public function testExplicitUpdateActionIsChecked(): void
    {
        $definition = self::DEFINITION;
        $definition[6] = 'CASCADE';
        $repair = $this->fixture([$this->key()]);

        $this->assertSame('conflict', $repair->inspect($definition)['status']);
    }

    public function testOrphansBlockRestorationWithoutDeletingData(): void
    {
        $state = new \stdClass();
        $repair = $this->fixture([], 7, state: $state);
        $result = $repair->inspect(self::DEFINITION);
        $this->assertSame('blocked', $result['status']);
        $this->assertSame(7, $result['orphanCount']);

        try {
            $repair->restore(self::DEFINITION);
            $this->fail('Expected blocked exception.');
        } catch (\RuntimeException) {
            $this->assertSame(0, $state->tableAlterCalls);
        }
    }

    public function testExistingKeysWithOrphansAreAlsoReported(): void
    {
        $repair = $this->fixture([$this->key()], 2);

        $this->assertSame('blocked', $repair->inspect(self::DEFINITION)['status']);
    }

    public function testMissingColumnsAreReportedBeforeQueryingRows(): void
    {
        $repair = $this->fixture([], 0, targetColumns: []);
        $queries = 0;
        DB::listen(static function ($query) use (&$queries): void {
            if (str_contains(strtoupper($query->sql), 'COUNT(*)')) {
                ++$queries;
            }
        });

        $this->assertSame('blocked', $repair->inspect(self::DEFINITION)['status']);
        $this->assertSame(0, $queries);
    }

    public function testMissingTablesAreReportedBeforeQueryingRows(): void
    {
        $repair = $this->fixture([], 0, targetExists: false);
        $queries = 0;
        DB::listen(static function ($query) use (&$queries): void {
            if (str_contains(strtoupper($query->sql), 'COUNT(*)')) {
                ++$queries;
            }
        });

        $this->assertSame('blocked', $repair->inspect(self::DEFINITION)['status']);
        $this->assertSame(0, $queries);
    }

    public function testRestorationRefreshesMetadataAndIsIdempotent(): void
    {
        $state = new \stdClass();
        $key = $this->key();
        $repair = $this->fixture(state: $state, onRestore: static function ($table, $callback) use ($state, $key): void {
            $blueprint = new Blueprint(DB::connection(), $table);
            $callback($blueprint);
            $foreignCommands = array_values(array_filter($blueprint->getCommands(), static fn ($cmd) => 'foreign' === $cmd->name));
            self::assertCount(1, $foreignCommands);
            $cmd = $foreignCommands[0];
            self::assertTrue(str_starts_with($cmd->index, 'fk_ff_repair_') && \strlen($cmd->index) <= 63);
            self::assertSame(['id'], $cmd->columns);
            self::assertSame('freeform_submissions', $cmd->on);
            self::assertSame(['id'], $cmd->references);
            self::assertSame('CASCADE', $cmd->onDelete);
            self::assertNull($cmd->onUpdate);
            $state->keys = [$key];
        });

        $repair->restore(self::DEFINITION);
        $repair->restore(self::DEFINITION);
        $this->assertSame(1, $state->tableAlterCalls);
    }

    public function testOrphanSqlIgnoresNullReferencesAndUsesQuotedPrefixes(): void
    {
        $repair = $this->fixture();
        $captured = [];
        DB::listen(static function ($query) use (&$captured): void {
            if (str_contains(strtoupper($query->sql), 'COUNT(*)')) {
                $captured[] = $query->sql;
            }
        });

        $repair->inspect(self::DEFINITION);
        $this->assertCount(1, $captured);
        $this->assertStringContainsString('ff_child."id" IS NOT NULL', $captured[0]);
        $this->assertStringContainsString('NOT EXISTS', $captured[0]);
        $this->assertStringContainsString('"craft_freeform_submissions_contact_1"', $captured[0]);
        $this->assertStringContainsString('"craft_freeform_submissions"', $captured[0]);
    }

    public function testOrphanQueryAgainstRealRows(): void
    {
        $repair = $this->fixture();
        DB::statement('INSERT INTO craft_freeform_submissions VALUES (1)');
        DB::statement('INSERT INTO craft_freeform_submissions_contact_1 VALUES (1), (2), (NULL)');

        $this->assertSame(1, $repair->inspect(self::DEFINITION)['orphanCount']);
        $this->assertSame(3, DB::table('freeform_submissions_contact_1')->count());
    }

    public function testDefinitionsIncludeRulesAndOnlyPrefixedContentTables(): void
    {
        DB::statement('CREATE TABLE craft_freeform_submissions_contact_1 (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_submissions__2 (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_submissions_tracking_parameters (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE backup_craft_freeform_submissions_contact_1 (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE other_freeform_submissions_contact_1 (id INTEGER PRIMARY KEY)');

        $definitions = (new ForeignKeyRepair())->getDefinitions();
        $sources = array_column($definitions, 1);

        $this->assertContains('{{%freeform_rules_fields}}', $sources);
        $this->assertContains('{{%freeform_rules_integrations}}', $sources);
        $this->assertContains('{{%freeform_survey_preferences}}', $sources);
        $this->assertContains('{{%freeform_submissions_contact_1}}', $sources);
        $this->assertContains('{{%freeform_submissions__2}}', $sources);
        $this->assertNotContains('{{%backup_craft_freeform_submissions_contact_1}}', $sources);
        $this->assertNotContains('{{%other_freeform_submissions_contact_1}}', $sources);
        $counts = array_count_values($sources);
        $this->assertSame(1, $counts['{{%freeform_submissions_tracking_parameters}}'] ?? 0);
    }

    public function testDifferentPostgresReferenceSchemaIsReported(): void
    {
        $key = $this->key();
        $key['foreign_schema'] = 'other';
        $repair = $this->fixture([$key]);

        $this->assertSame('conflict', $repair->inspect(self::DEFINITION)['status']);
    }

    public function testAllSixHistoricalRuleKeysAcceptDefaultUpdateActions(): void
    {
        $repair = new ForeignKeyRepair();
        $definitions = array_filter($repair->getDefinitions(), static fn ($definition) => \in_array($definition[1], ['{{%freeform_rules_integrations}}', '{{%freeform_rules_submit_form}}', '{{%freeform_rules_buttons}}'], true));
        $this->assertCount(6, $definitions);
        foreach ($definitions as $definition) {
            foreach (['RESTRICT', 'NO ACTION', null] as $action) {
                $key = $this->key();
                $key['columns'] = (array) $definition[2];
                $key['foreign_columns'] = (array) $definition[4];
                $key['foreign_table'] = 'craft_'.trim($definition[3], '{}%');
                $key['on_update'] = $action;
                $state = new \stdClass();
                $historical = $this->fixture([$key], 0, true, $definition, state: $state);
                $this->assertSame('ok', $historical->inspect($definition)['status']);
                $historical->restore($definition);
                $this->assertSame(0, $state->tableAlterCalls);
            }
        }
    }

    public function testHistoricalCompatibilityDoesNotAcceptWrongDeleteOrUpdateActions(): void
    {
        $definition = [null, '{{%freeform_rules_buttons}}', ['id'], '{{%freeform_rules}}', ['id'], 'CASCADE', 'CASCADE'];
        $key = $this->key();
        $key['foreign_table'] = 'craft_freeform_rules';
        $key['on_update'] = 'SET NULL';
        $repair = $this->fixture([$key], 0, true, $definition);
        $result = $repair->inspect($definition);
        $this->assertSame('conflict', $result['status']);
        $this->assertStringContainsString('ON UPDATE SET NULL', $result['message']);
        $key['on_update'] = 'RESTRICT';
        $key['on_delete'] = 'RESTRICT';
        $repair = $this->fixture([$key], 0, true, $definition);
        $this->assertSame('conflict', $repair->inspect($definition)['status']);
    }

    private function countingFixture(array $keys = [], int $orphans = 0, bool $targetExists = true): array
    {
        $repair = $this->fixture($keys, $orphans, $targetExists);
        $queries = (object) ['countQueries' => 0];
        DB::listen(static function ($query) use ($queries): void {
            if (str_contains(strtoupper($query->sql), 'COUNT(*)')) {
                ++$queries->countQueries;
            }
        });

        return [$repair, $queries];
    }

    private function fixture(
        array $keys = [],
        int $orphans = 0,
        bool $targetExists = true,
        array $definition = self::DEFINITION,
        ?array $targetColumns = null,
        ?\stdClass $state = null,
        ?\Closure $onRestore = null,
    ): ForeignKeyRepair {
        $source = 'craft_'.trim($definition[1], '{}%');
        $target = 'craft_'.trim($definition[3], '{}%');
        DB::statement('DROP TABLE IF EXISTS '.$source);
        DB::statement('DROP TABLE IF EXISTS '.$target);
        $sourceCols = array_unique((array) $definition[2]);
        $targetCols = $targetColumns ?? array_unique((array) $definition[4]);
        DB::statement('CREATE TABLE '.$source.' ('.implode(', ', array_map(static fn ($c) => $c.' INTEGER', $sourceCols)).')');
        if ($targetExists) {
            DB::statement('CREATE TABLE '.$target.' ('.implode(', ', array_map(static fn ($c) => $c.' INTEGER', $targetCols ?: ['_placeholder'])).')');
        }
        for ($i = 1; $i <= $orphans; ++$i) {
            $values = [];
            foreach ($sourceCols as $c) {
                $values[$c] = 9000 + $i;
            }
            DB::table(substr($source, \strlen('craft_')))->insert($values);
        }

        $state ??= new \stdClass();
        $state->keys = $keys;
        $state->tableAlterCalls = 0;

        $connection = DB::connection();
        $builder = $connection->getSchemaBuilder();
        Schema::swap(new class($builder, $state, $onRestore) {
            public function __construct(
                private object $builder,
                private \stdClass $state,
                private ?\Closure $onRestore,
            ) {}

            public function getForeignKeys(string $table): array
            {
                return $this->state->keys;
            }

            public function table(string $table, \Closure $callback): void
            {
                ++$this->state->tableAlterCalls;
                if ($this->onRestore) {
                    ($this->onRestore)($table, $callback);
                }
            }

            public function __call(string $name, array $arguments): mixed
            {
                return $this->builder->{$name}(...$arguments);
            }
        });

        return new ForeignKeyRepair();
    }

    private function key(): array
    {
        return [
            'name' => 'historical_arbitrary_name',
            'columns' => ['id'],
            'foreign_schema' => null,
            'foreign_table' => 'craft_freeform_submissions',
            'foreign_columns' => ['id'],
            'on_delete' => 'CASCADE',
            'on_update' => 'RESTRICT',
        ];
    }
}
