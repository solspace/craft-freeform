<?php

namespace Solspace\Freeform\Tests\Migrations;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\migrations\m261028_120000_AddActivityLog;
use Solspace\Freeform\migrations\m261106_190000_AddActivityResolution;
use Solspace\Freeform\migrations\m261106_220000_ClassifyActivityNotices;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class ActivitySchemaUpgradeTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([false])]
    #[TestWith([true])]
    public function testActivityMigrationsPreserveHistoryAndCanBeRunAgain(bool $existingTable): void
    {
        $config = new class extends ProjectConfig {
            public bool $readOnly = false;
            public ?string $mode = null;

            public function __construct() {}

            public function get(?string $path = null, bool $parse = false): mixed
            {
                return 'plugins.freeform.settings.activityMode' === $path ? $this->mode : null;
            }

            public function set(string $path, mixed $value, ?string $message = null, bool $updateTimestamp = true, bool $force = false): bool
            {
                $this->mode = $value;

                return true;
            }
        };
        app()->instance(ProjectConfig::class, $config);
        ob_start();

        try {
            if ($existingTable) {
                Schema::create('freeform_activity', static function (Blueprint $table): void {
                    $table->integer('id', true);
                    $table->text('event')->nullable();
                    $table->text('category')->nullable();
                    $table->text('level')->nullable();
                    $table->text('metadata')->nullable();
                    $table->text('dateCreated')->nullable();
                    $table->text('dateUpdated')->nullable();
                });
                DB::table('freeform_activity')->insert([
                    'id' => 7,
                    'event' => 'spam',
                    'category' => 'spam',
                    'level' => 'warning',
                    'metadata' => '{"reason":"existing history"}',
                    'dateCreated' => '2026-11-01 12:00:00',
                    'dateUpdated' => '2026-11-01 12:00:00',
                ]);
            }

            foreach ([m261028_120000_AddActivityLog::class, m261106_190000_AddActivityResolution::class, m261106_220000_ClassifyActivityNotices::class] as $migrationClass) {
                $migration = new $migrationClass();
                self::assertTrue($migration->safeUp());
                self::assertTrue($migration->safeUp());
            }

            self::assertSame('minimal', $config->mode);
            self::assertTrue(Schema::hasColumn('freeform_activity', 'resolvedAt'));
            $indexes = SoftSchema::indexes('freeform_activity');
            $indexColumns = array_column($indexes, 'columns');
            self::assertContains(['resolvedAt', 'level', 'dateCreated'], $indexColumns);
            $rows = DB::table('freeform_activity')->get()->map(static fn (object $row): array => (array) $row)->all();
            self::assertCount($existingTable ? 1 : 0, $rows);
            if ($existingTable) {
                self::assertSame(7, (int) $rows[0]['id']);
                self::assertSame('notice', $rows[0]['level']);
                self::assertSame('{"reason":"existing history"}', $rows[0]['metadata']);
                self::assertSame('2026-11-01 12:00:00', $rows[0]['dateUpdated']);
                self::assertNull($rows[0]['resolvedAt']);
            } else {
                self::assertGreaterThanOrEqual(7, \count($indexes));
            }
        } finally {
            Schema::dropIfExists('freeform_activity');
            ob_end_clean();
        }
    }
}
