<?php

namespace Solspace\Freeform\Tests\Migrations;

use CraftCms\Cms\Database\Table;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Migrations\CraftFieldSettingsUpgrade;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(CraftFieldSettingsUpgrade::class)]
class CraftFieldSettingsUpgradeTest extends TestCase
{
    use UsesCraft6Container;

    public function testOnlyTheCraftConditionUpgradeNormalizesEmptyFieldSettings(): void
    {
        config(['database.connections.testing.prefix' => 'craft_']);
        DB::purge('testing');
        Schema::create(Table::FIELDS, static function (Blueprint $table): void {
            $table->id();
            $table->text('settings')->nullable();
        });

        $fields = DB::table(Table::FIELDS);
        $originalSettings = ['', null, '{}', '{"limit":10}', ' ', 'not-json'];
        foreach ($originalSettings as $settings) {
            $fields->insert(['settings' => $settings]);
        }
        $fields->orderBy('id');

        $migration = new class extends Migration {};
        $name = '2026_09_27_065350_migrate_stored_condition_types';

        CraftFieldSettingsUpgrade::normalize(new MigrationStarted($migration, 'up', 'unrelated_migration'));
        CraftFieldSettingsUpgrade::normalize(new MigrationStarted($migration, 'down', $name));
        self::assertSame($originalSettings, $fields->pluck('settings')->all());

        CraftFieldSettingsUpgrade::normalize(new MigrationStarted($migration, 'up', $name));

        $originalSettings[0] = null;
        self::assertSame($originalSettings, $fields->pluck('settings')->all());

        CraftFieldSettingsUpgrade::normalize(new MigrationStarted($migration, 'up', $name));
        self::assertSame($originalSettings, $fields->pluck('settings')->all());
    }
}
