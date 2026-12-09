<?php

namespace Solspace\Freeform\Tests\Library\Database;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\OrphanedSubmissionScanner;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(OrphanedSubmissionScanner::class)]
class OrphanedSubmissionScannerTest extends TestCase
{
    use UsesCraft6Container;

    private OrphanedSubmissionScanner $scanner;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is required for the row-level scan test.');
        }

        config(['database.connections.testing.prefix' => 'craft_']);
        DB::purge('testing');
        DB::statement('CREATE TABLE craft_freeform_submissions (id INTEGER PRIMARY KEY, formId INTEGER)');
        DB::statement('CREATE TABLE craft_elements (id INTEGER PRIMARY KEY, dateDeleted TEXT)');
        DB::statement('CREATE TABLE craft_freeform_forms (id INTEGER PRIMARY KEY)');
        DB::table('freeform_forms')->insert(['id' => 1]);

        $this->scanner = new OrphanedSubmissionScanner();
    }

    public function testCountsEachSubmissionOnceAndKeepsSoftDeletedElements(): void
    {
        DB::statement('INSERT INTO craft_freeform_submissions VALUES (1, 1), (2, 1), (3, 99), (4, 99), (5, 1)');
        DB::statement("INSERT INTO craft_elements VALUES (1, NULL), (3, NULL), (5, '2026-10-01')");

        $result = $this->scanner->scan();
        $this->assertSame(5, $result['scanned']);
        $this->assertSame(3, $result['affected']);
        $this->assertTrue($result['complete']);
        $this->assertSame(5, DB::table('freeform_submissions')->count());
    }

    public function testBatchesSkipIdGapsAndExcludeNewSubmissions(): void
    {
        $rows = [];
        for ($id = 1; $id <= 1001; ++$id) {
            $rows[] = ['id' => $id * 10, 'formId' => 1];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('freeform_submissions')->insert($chunk);
        }

        $first = $this->scanner->scan();
        $this->assertSame(1000, $first['scanned']);
        $this->assertSame(1000, $first['affected']);
        $this->assertFalse($first['complete']);
        DB::statement('INSERT INTO craft_freeform_submissions VALUES (20000, 1)');
        $last = $this->scanner->scan($first['cursor'], $first['maxId']);
        $this->assertSame(1, $last['scanned']);
        $this->assertSame(1, $last['affected']);
        $this->assertTrue($last['complete']);
        $this->assertSame(10010, $last['maxId']);
    }

    public function testEmptyDatabaseCompletesWithoutAffectedRows(): void
    {
        $this->assertSame(['cursor' => 0, 'maxId' => 0, 'scanned' => 0, 'affected' => 0, 'complete' => true], $this->scanner->scan());
    }

    public function testNegativeCursorIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->scanner->scan(-1);
    }
}
