<?php

namespace Solspace\Freeform\Tests\Bundles\Migrations;

use CraftCms\Cms\Plugin\Contracts\PluginInterface;
use CraftCms\Cms\Plugin\Events\PluginUninstalling;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Migrations\RemoveForeignKeys;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(RemoveForeignKeys::class)]
class RemoveForeignKeysTest extends TestCase
{
    use UsesCraft6Container;

    private ?RemoveForeignKeys $bundle = null;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite is required.');
        }

        config(['database.connections.testing.prefix' => 'site_']);
        DB::purge('testing');
    }

    protected function tearDown(): void
    {
        if ($this->bundle) {
            Event::forget(PluginUninstalling::class);
        }
    }

    public function testUninstallingAnotherPluginDoesNotAccessTheDatabase(): void
    {
        $freeform = (new \ReflectionClass(Freeform::class))->newInstanceWithoutConstructor();
        app()->instance(Freeform::class, $freeform);
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            ++$queries;
        });

        $this->bundle = new RemoveForeignKeys();
        Event::dispatch(new PluginUninstalling($this->createStub(PluginInterface::class)));
        self::assertSame(0, $queries);
    }

    public function testFreeformUninstallOnlyDropsKeysOnItsOwnPrefixedTables(): void
    {
        $freeform = (new \ReflectionClass(Freeform::class))->newInstanceWithoutConstructor();
        app()->instance(Freeform::class, $freeform);

        DB::statement('CREATE TABLE site_freeform_parent (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE site_freeform_submissions (id INTEGER PRIMARY KEY, parentId INTEGER, FOREIGN KEY (parentId) REFERENCES site_freeform_parent(id))');
        DB::statement('CREATE TABLE site_freeform_submissions_contact_1 (id INTEGER PRIMARY KEY, submissionId INTEGER, FOREIGN KEY (submissionId) REFERENCES site_freeform_submissions(id))');
        DB::statement('CREATE TABLE backup_site_freeform_submissions (id INTEGER PRIMARY KEY, parentId INTEGER, FOREIGN KEY (parentId) REFERENCES site_freeform_parent(id))');
        DB::statement('CREATE TABLE siteXfreeform_submissions (id INTEGER PRIMARY KEY, parentId INTEGER, FOREIGN KEY (parentId) REFERENCES site_freeform_parent(id))');
        DB::statement('CREATE TABLE site_entries (id INTEGER PRIMARY KEY, parentId INTEGER, FOREIGN KEY (parentId) REFERENCES site_freeform_parent(id))');

        $this->bundle = new RemoveForeignKeys();
        Event::dispatch(new PluginUninstalling($freeform));

        self::assertSame([], Schema::getForeignKeys('freeform_submissions'));
        self::assertSame([], Schema::getForeignKeys('freeform_submissions_contact_1'));
        self::assertNotEmpty(Schema::getForeignKeys('entries'));
        self::assertNotEmpty(DB::select('PRAGMA foreign_key_list(backup_site_freeform_submissions)'));
        self::assertNotEmpty(DB::select('PRAGMA foreign_key_list(siteXfreeform_submissions)'));
    }
}
