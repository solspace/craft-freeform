<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261116_143000_AddAllowedExportTypesToProfiles;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261116_143000_AddAllowedExportTypesToProfiles::class)]
class AllowedExportFormatsMigrationTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([''])]
    #[TestWith(['craft_'])]
    public function testUpgradePreservesExistingProfilesWithOrWithoutATablePrefix(string $prefix): void
    {
        config(['database.connections.testing.prefix' => $prefix]);
        DB::purge('testing');
        Schema::create('freeform_export_profiles', static function (Blueprint $table): void {
            $table->integer('id', true);
            $table->text('name');
            $table->text('statuses');
        });
        DB::table('freeform_export_profiles')->insert(['id' => 7, 'name' => 'Existing export', 'statuses' => '*']);
        $migration = new m261116_143000_AddAllowedExportTypesToProfiles();
        ob_start();

        try {
            self::assertTrue($migration->up());
            self::assertTrue($migration->up());
            self::assertTrue(Schema::hasColumn('freeform_export_profiles', 'allowedExportTypes'));
            $row = (array) DB::table('freeform_export_profiles')->where('id', 7)->first();
            self::assertNull($row['allowedExportTypes']);
            self::assertSame('Existing export', $row['name']);
            self::assertSame('*', $row['statuses']);
            DB::table('freeform_export_profiles')->where('id', 7)->update(['allowedExportTypes' => '["csv"]']);
            self::assertTrue($migration->up());
            self::assertSame('["csv"]', DB::table('freeform_export_profiles')->where('id', 7)->value('allowedExportTypes'));
        } finally {
            Schema::dropIfExists('freeform_export_profiles');
            ob_end_clean();
        }
    }
}
