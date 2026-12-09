<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\IntegrityScan;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(IntegrityScan::class)]
class IntegrityScanTest extends TestCase
{
    use UsesCraft6Container;

    private IntegrityScan $scan;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is required for the row-level integrity test.');
        }

        config(['database.connections.testing.prefix' => 'craft_']);
        DB::purge('testing');
        $this->scan = new IntegrityScan();
    }

    public function testMultipleMissingParentsCountEachRowOnceAndIgnoreNulls(): void
    {
        DB::statement('CREATE TABLE craft_child (id INTEGER PRIMARY KEY, aId INTEGER, bId INTEGER)');
        DB::statement('CREATE TABLE craft_parent (id INTEGER PRIMARY KEY)');
        DB::statement('INSERT INTO craft_parent VALUES (1)');
        DB::statement('INSERT INTO craft_child VALUES (1, 1, 1), (2, 99, 1), (3, 99, 99), (4, NULL, NULL)');
        $task = ['type' => 'orphans', 'table' => '{{%child}}', 'error' => null, 'definitions' => [
            [null, '{{%child}}', 'aId', '{{%parent}}', 'id', null, null],
            [null, '{{%child}}', 'bId', '{{%parent}}', 'id', null, null],
        ]];
        $result = $this->scan->scanTask($task);
        $this->assertSame(4, $result['scanned']);
        $this->assertSame(2, $result['affected']);
        $this->assertTrue($result['complete']);
        $this->assertSame(4, DB::table('child')->count());
    }

    public function testRetainedSubmissionChildrenWithMissingRootParentsAreCounted(): void
    {
        DB::statement('CREATE TABLE craft_child (id INTEGER PRIMARY KEY, submissionId INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_submissions (id INTEGER PRIMARY KEY, formId INTEGER)');
        DB::statement('CREATE TABLE craft_elements (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_forms (id INTEGER PRIMARY KEY)');
        DB::statement('INSERT INTO craft_freeform_forms VALUES (1)');
        DB::statement('INSERT INTO craft_elements VALUES (1), (3)');
        DB::statement('INSERT INTO craft_freeform_submissions VALUES (1, 1), (2, 1), (3, 99)');
        DB::statement('INSERT INTO craft_child VALUES (1, 1), (2, 2), (3, 3), (4, 99)');
        $task = ['type' => 'orphans', 'table' => '{{%child}}', 'error' => null, 'definitions' => [[null, '{{%child}}', 'submissionId', '{{%freeform_submissions}}', 'id', null, null]]];
        $this->assertSame(3, $this->scan->scanTask($task)['affected']);
    }

    public function testDuplicateCountsIncludeWholeGroupsAndExemptNullableValues(): void
    {
        DB::statement('CREATE TABLE craft_child (id INTEGER, a TEXT, b INTEGER)');
        DB::statement("INSERT INTO craft_child VALUES (1, 'x', 1), (2, 'x', 1), (3, 'x', 1), (4, 'x', 2), (5, NULL, 1), (6, NULL, 1)");
        $task = ['type' => 'duplicates', 'table' => '{{%child}}', 'columns' => ['a', 'b'], 'error' => null];
        $this->assertSame(3, $this->scan->scanTask($task)['affected']);
        $this->assertSame(6, DB::table('child')->count());
    }

    public function testMissingSchemaIsExplicitlySkipped(): void
    {
        $result = $this->scan->scanTask(['type' => 'orphans', 'table' => '{{%missing}}', 'error' => 'Missing table']);
        $this->assertSame('Missing table', $result['error']);
        $this->assertTrue($result['complete']);
    }

    public function testRelatedOrphansAreBatchedAcrossSparseIds(): void
    {
        DB::statement('CREATE TABLE craft_child (id INTEGER PRIMARY KEY, parentId INTEGER)');
        DB::statement('CREATE TABLE craft_parent (id INTEGER PRIMARY KEY)');
        $rows = [];
        for ($id = 1; $id <= 1001; ++$id) {
            $rows[] = ['id' => $id * 10, 'parentId' => 99];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('child')->insert($chunk);
        }
        $task = ['type' => 'orphans', 'table' => '{{%child}}', 'error' => null, 'definitions' => [[null, '{{%child}}', 'parentId', '{{%parent}}', 'id', null, null]]];
        $first = $this->scan->scanTask($task);
        $this->assertSame(1000, $first['affected']);
        $this->assertFalse($first['complete']);
        DB::statement('INSERT INTO craft_child VALUES (20000, 99)');
        $last = $this->scan->scanTask($task, $first['cursor'], $first['maxId']);
        $this->assertSame(1, $last['affected']);
        $this->assertTrue($last['complete']);
    }

    public function testTaskDiscoveryUsesMetadataAndOnlyChecksUnprotectedUniqueValues(): void
    {
        DB::statement('CREATE TABLE craft_freeform_submissions_contact_1 (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_submissions (id INTEGER PRIMARY KEY, formId INTEGER)');
        DB::statement('CREATE TABLE craft_freeform_forms (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_elements (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE craft_freeform_statuses (id INTEGER PRIMARY KEY, handle TEXT)');

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $tasks = $this->scan->getTasks();
        foreach ($queries as $sql) {
            self::assertStringNotContainsString('COUNT(*)', strtoupper($sql));
        }
        $duplicates = array_values(array_filter($tasks, static fn ($task) => 'duplicates' === $task['type']));
        $this->assertCount(1, $duplicates);
        $this->assertSame(['handle'], $duplicates[0]['columns']);
        $content = array_values(array_filter($tasks, static fn ($task) => 'craft_freeform_submissions_contact_1' === $task['table']));
        $this->assertCount(1, $content);
        $this->assertNull($content[0]['error']);
    }
}
