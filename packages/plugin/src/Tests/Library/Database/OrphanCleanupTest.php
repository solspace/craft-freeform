<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\ForeignKeyRepair;
use Solspace\Freeform\Library\Database\OrphanCleanup;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(OrphanCleanup::class)]
class OrphanCleanupTest extends TestCase
{
    use UsesCraft6Container;

    private int $writes = 0;
    private ?string $failOn = null;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is required for the row-level cleanup test.');
        }

        config(['database.connections.testing.prefix' => 'craft_']);
        DB::purge('testing');
        DB::connection()->beforeExecuting(function (string $query): void {
            if (preg_match('/^(DELETE|UPDATE)\b/i', ltrim($query))) {
                ++$this->writes;
                if ($this->failOn && str_starts_with($query, $this->failOn)) {
                    throw new \RuntimeException('Simulated write failure');
                }
            }
        });
    }

    public function testPreviewAndApplyIncludeDescendantsAndPreserveLiveAndNullableData(): void
    {
        DB::statement('CREATE TABLE craft_elements (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_forms (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_submissions (id INTEGER PRIMARY KEY, formId INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_submissions_contact_1 (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_child (id INTEGER PRIMARY KEY, submissionId INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_grandchild (id INTEGER PRIMARY KEY, childId INTEGER)');
        DB::statement('INSERT INTO craft_elements VALUES (1), (3)');
        DB::statement('INSERT INTO craft_freeform_forms VALUES (1)');
        DB::statement('INSERT INTO craft_freeform_submissions VALUES (1, 1), (2, 1), (3, 99)');
        DB::statement('INSERT INTO craft_freeform_submissions_contact_1 VALUES (1), (2), (3), (4)');
        DB::statement('INSERT INTO craft_freeform_child VALUES (1, 1), (2, 2), (3, 3), (4, 99), (5, NULL)');
        DB::statement('INSERT INTO craft_freeform_grandchild VALUES (1, 1), (2, 2), (3, 3), (4, 4), (5, 99)');
        $definitions = [
            $this->definition('freeform_child', 'submissionId', 'freeform_submissions'),
            $this->definition('freeform_grandchild', 'childId', 'freeform_child'),
            $this->definition('freeform_submissions', 'id', 'elements'),
            $this->definition('freeform_submissions', 'formId', 'freeform_forms'),
            $this->definition('freeform_submissions_contact_1', 'id', 'freeform_submissions'),
        ];
        $cleanup = $this->fixture($definitions);
        $preview = $cleanup->run();
        $this->assertSame(12, array_sum(array_column($preview, 'deleted')));
        $this->assertSame(0, $this->writes);
        $this->assertSame(3, DB::table('freeform_submissions')->count());
        $this->assertSame($preview, $cleanup->run(true));
        $this->assertSame(1, DB::table('freeform_submissions')->count());
        $this->assertSame(1, DB::table('freeform_submissions_contact_1')->count());
        $this->assertSame(2, DB::table('freeform_child')->count());
        $this->assertSame(2, DB::table('elements')->count());
        $this->assertSame(0, array_sum(array_column($cleanup->run(true), 'deleted')));
    }

    public function testSetNullRelationshipsPreserveOwnersAndExcludeRowsToDelete(): void
    {
        DB::statement('CREATE TABLE craft_users (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_sites (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_forms (id INTEGER PRIMARY KEY, userId INTEGER, siteId INTEGER)');
        DB::statement('INSERT INTO craft_users VALUES (1)');
        DB::statement('INSERT INTO craft_sites VALUES (1)');
        DB::statement('INSERT INTO craft_freeform_forms VALUES (1, 1, 1), (2, 99, 1), (3, NULL, 1), (4, 99, 99)');
        $clear = $this->definition('freeform_forms', 'userId', 'users');
        $clear[5] = 'SET NULL';
        $cleanup = $this->fixture([$clear, $this->definition('freeform_forms', 'siteId', 'sites')]);
        $preview = $cleanup->run();
        $this->assertSame([['table' => 'craft_freeform_forms', 'deleted' => 1, 'cleared' => 1]], $preview);
        $this->assertSame($preview, $cleanup->run(true));
        $this->assertSame(3, DB::table('freeform_forms')->count());
        $this->assertNull(DB::table('freeform_forms')->where('id', 2)->value('userId'));
    }

    public function testCompositeReferencesExemptAnyNullComponent(): void
    {
        DB::statement('CREATE TABLE craft_parent (id INTEGER PRIMARY KEY, locale INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_child (id INTEGER PRIMARY KEY, parentId INTEGER, locale INTEGER)');
        DB::statement('INSERT INTO craft_parent VALUES (1, 1)');
        DB::statement('INSERT INTO craft_freeform_child VALUES (1, 1, 1), (2, 1, 2), (3, NULL, 99), (4, 99, NULL)');
        $definition = $this->definition('freeform_child', 'parentId', 'parent');
        $definition[2] = ['parentId', 'locale'];
        $definition[4] = ['id', 'locale'];
        $cleanup = $this->fixture([$definition]);
        $this->assertSame(1, $cleanup->run(true)[0]['deleted']);
        $this->assertSame(3, DB::table('freeform_child')->count());
    }

    public function testFailureRollsBackEarlierDeletes(): void
    {
        DB::statement('CREATE TABLE craft_parent (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_child (id INTEGER PRIMARY KEY, parentId INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_grandchild (id INTEGER PRIMARY KEY, childId INTEGER)');
        DB::statement('INSERT INTO craft_freeform_child VALUES (1, 99)');
        DB::statement('INSERT INTO craft_freeform_grandchild VALUES (1, 1)');
        $cleanup = $this->fixture([
            $this->definition('freeform_child', 'parentId', 'parent'),
            $this->definition('freeform_grandchild', 'childId', 'freeform_child'),
        ]);
        $this->failOn = 'DELETE FROM "craft_freeform_child"';

        try {
            $cleanup->run(true);
            $this->fail('The cleanup should fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated write failure', $e->getMessage());
        }
        $this->assertSame(2, $this->writes);
        $this->assertSame(1, DB::table('freeform_grandchild')->count());
    }

    public function testSurvivingCascadesAndSetNullReferencesMatchThePreview(): void
    {
        DB::statement('CREATE TABLE craft_parent (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_child (id INTEGER PRIMARY KEY, parentId INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_grandchild (id INTEGER PRIMARY KEY, childId INTEGER REFERENCES craft_freeform_child(id) ON DELETE CASCADE)');
        DB::statement('CREATE TABLE craft_freeform_owner (id INTEGER PRIMARY KEY, childId INTEGER REFERENCES craft_freeform_child(id) ON DELETE SET NULL)');
        DB::statement('INSERT INTO craft_freeform_child VALUES (1, 99)');
        DB::statement('INSERT INTO craft_freeform_grandchild VALUES (1, 1)');
        DB::statement('INSERT INTO craft_freeform_owner VALUES (1, 1)');
        DB::statement('PRAGMA foreign_keys = ON');
        $clear = $this->definition('freeform_owner', 'childId', 'freeform_child');
        $clear[5] = 'SET NULL';
        $cleanup = $this->fixture([
            $this->definition('freeform_child', 'parentId', 'parent'),
            $this->definition('freeform_grandchild', 'childId', 'freeform_child'),
            $clear,
        ]);
        $preview = $cleanup->run();
        $this->assertSame(2, array_sum(array_column($preview, 'deleted')));
        $this->assertSame(1, array_sum(array_column($preview, 'cleared')));
        $this->assertSame($preview, $cleanup->run(true));
        $this->assertSame(1, DB::table('freeform_owner')->count());
        $this->assertNull(DB::table('freeform_owner')->value('childId'));
    }

    public function testCyclesAreRejectedBeforeWriting(): void
    {
        DB::statement('CREATE TABLE craft_freeform_a (id INTEGER PRIMARY KEY, bId INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_b (id INTEGER PRIMARY KEY, aId INTEGER)');
        $cleanup = $this->fixture([
            $this->definition('freeform_a', 'bId', 'freeform_b'),
            $this->definition('freeform_b', 'aId', 'freeform_a'),
        ]);

        try {
            $cleanup->run(true);
            $this->fail('Cyclic relationships should require review.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Cyclic', $e->getMessage());
        }
        $this->assertSame(0, $this->writes);
    }

    public function testMissingSchemaPreventsAllWrites(): void
    {
        DB::statement('CREATE TABLE craft_parent (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_child (id INTEGER PRIMARY KEY, parentId INTEGER)');
        DB::statement('INSERT INTO craft_freeform_child VALUES (1, 99)');
        $cleanup = $this->fixture([
            $this->definition('freeform_child', 'parentId', 'parent'),
            $this->definition('missing_child', 'parentId', 'parent'),
        ]);

        try {
            $cleanup->run(true);
            $this->fail('The cleanup should reject the missing table.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('required table is missing', $e->getMessage());
        }
        $this->assertSame(0, $this->writes);
    }

    public function testConflictingConstraintPreventsAllWrites(): void
    {
        DB::statement('CREATE TABLE craft_parent (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_child (id INTEGER PRIMARY KEY, parentId INTEGER REFERENCES craft_parent(id) ON DELETE RESTRICT)');
        $cleanup = $this->fixture([$this->definition('freeform_child', 'parentId', 'parent')]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('differs from the expected relationship');
        $cleanup->run(true);
    }

    public function testAllShippedRelationshipsCanBePlanned(): void
    {
        $results = $this->fixture(null)->run();
        $this->assertGreaterThan(30, \count($results));
        $this->assertSame(0, array_sum(array_column($results, 'deleted')));
        $this->assertSame(0, $this->writes);
    }

    private function definition(string $table, string $column, string $parent): array
    {
        return [null, '{{%'.$table.'}}', $column, '{{%'.$parent.'}}', 'id', 'CASCADE', null];
    }

    private function fixture(?array $definitions): OrphanCleanup
    {
        if (null === $definitions) {
            $definitions = (new ForeignKeyRepair())->getDefinitions();
            $tables = [];
            foreach ($definitions as $definition) {
                foreach ([1 => 2, 3 => 4] as $tableIndex => $columnIndex) {
                    $table = SoftSchema::rawName($definition[$tableIndex]);
                    $tables[$table] = array_unique(array_merge($tables[$table] ?? ['id'], (array) $definition[$columnIndex]));
                }
            }
            foreach ($tables as $table => $columns) {
                if (!Schema::hasTable(SoftSchema::softName($table))) {
                    DB::statement('CREATE TABLE '.SoftSchema::quoteTable($table).' ('.implode(', ', array_map(static fn ($column) => SoftSchema::quoteColumn($column).' INTEGER', $columns)).')');
                }
            }
        }
        $repair = $this->getMockBuilder(ForeignKeyRepair::class)->onlyMethods(['getDefinitions'])->getMock();
        $repair->method('getDefinitions')->willReturn($definitions);
        $cleanup = $this->getMockBuilder(OrphanCleanup::class)->onlyMethods(['createRepair'])->getMock();
        $cleanup->method('createRepair')->willReturn($repair);

        return $cleanup;
    }
}
