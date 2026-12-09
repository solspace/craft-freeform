<?php

namespace Solspace\Freeform\Tests\Migrations;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\ExportFormatting;
use Solspace\Freeform\Library\Configuration\ExportFormattingUpgrade;
use Solspace\Freeform\Library\DataObjects\ExportSettings;
use Solspace\Freeform\migrations\m261116_201500_MoveExportFormattingToExports;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class ExportFormattingUpgradeTest extends TestCase
{
    use UsesCraft6Container;

    public function testEveryLegacyCombinationRetainsTheSameExporterBehavior(): void
    {
        for ($bits = 0; $bits < 16; ++$bits) {
            $legacy = [];
            foreach (ExportFormatting::LEGACY_KEYS as $index => $key) {
                $legacy[$key] = ($bits & (1 << $index)) ? 'true' : 'false';
            }
            $settings = ExportSettings::fromFormatting(ExportFormatting::fromLegacySettings($legacy), 'Europe/Berlin');
            self::assertSame((bool) ($bits & 1), $settings->isRemoveNewlines());
            self::assertSame((bool) ($bits & 2), $settings->isExportLabels());
            self::assertSame((bool) ($bits & 4), $settings->isHandlesAsNames());
            self::assertSame((bool) ($bits & 8), $settings->isExportTrackedUrlParameters());
            self::assertSame('Europe/Berlin', $settings->getTimezone());
        }
    }

    public function testEarlierMigrationsKeepValuesUntilExportMigrationAndRuntimeDiscardsRetiredKeys(): void
    {
        $legacy = ['pluginName' => 'Preserved', 'removeNewlines' => 'true', 'exportLabels' => 'false', 'exportHandlesAsNames' => 'true', 'exportTrackedUrlParameters' => 'true'];
        $early = Settings::normalizeLegacySettings($legacy, preserveExportFormatting: true);
        foreach (ExportFormatting::LEGACY_KEYS as $key) {
            self::assertSame($legacy[$key], $early[$key]);
        }
        self::assertSame(ExportFormatting::fromLegacySettings($legacy), ExportFormatting::fromLegacySettings($early));
        $settings = new Settings($legacy);
        self::assertSame('Preserved', $settings->pluginName);
        foreach (ExportFormatting::LEGACY_KEYS as $key) {
            self::assertArrayNotHasKey($key, $settings->toArray());
        }
    }

    public function testEnvironmentValuesAreResolvedIntoIndependentExportPreferences(): void
    {
        $before = $_SERVER;

        try {
            $_SERVER['FF_EXPORT_FORMATTING'] = 'yes';
            $legacy = array_fill_keys(ExportFormatting::LEGACY_KEYS, '$FF_EXPORT_FORMATTING');
            self::assertSame(['headings' => 'handles', 'options' => 'labels', 'multiline' => 'singleLine', 'tracking' => 'include'], ExportFormatting::fromLegacySettings($legacy));
        } finally {
            $_SERVER = $before;
        }
    }

    #[TestWith([false, ''])]
    #[TestWith([true, 'craft_'])]
    public function testRealMigrationAddsColumnsHonorsPhpOverridesAndSupportsReadOnlyConfig(bool $readOnly, string $prefix): void
    {
        config([
            'database.connections.testing.prefix' => $prefix,
            'freeform' => ['exportLabels' => false, 'exportHandlesAsNames' => true],
        ]);
        DB::purge('testing');

        $projectConfig = new class($readOnly) extends ProjectConfig {
            public array $settings = ['pluginName' => 'Keep me', 'removeNewlines' => 'true', 'exportLabels' => 'true'];

            public function __construct(public bool $readOnly) {}

            public function get(?string $path = null, bool $parse = false): mixed
            {
                return $this->settings;
            }

            public function set(string $path, mixed $value, ?string $message = null, bool $updateTimestamp = true, bool $force = false): bool
            {
                $this->settings = $value;

                return true;
            }
        };
        app()->instance(ProjectConfig::class, $projectConfig);

        Schema::create('users', static function (Blueprint $table): void {
            $table->integer('id', true);
        });
        Schema::create('freeform_export_profiles', static function (Blueprint $table): void {
            $table->integer('id', true);
        });
        Schema::create('freeform_export_settings', static function (Blueprint $table): void {
            $table->integer('id', true);
            $table->integer('userId');
            $table->text('setting')->nullable();
        });
        DB::table('users')->insert(['id' => 7]);
        DB::table('freeform_export_profiles')->insert(['id' => 8]);
        ob_start();

        try {
            $migration = new m261116_201500_MoveExportFormattingToExports();
            self::assertTrue($migration->up());
            $formatting = json_decode((string) DB::table('freeform_export_profiles')->where('id', 8)->value('formatting'), true);
            self::assertSame(['headings' => 'handles', 'options' => 'values', 'multiline' => 'singleLine', 'tracking' => 'exclude'], $formatting);
            self::assertSame($formatting, json_decode((string) DB::table('freeform_export_settings')->where('userId', 7)->value('formatting'), true));
            self::assertSame('Keep me', $projectConfig->settings['pluginName']);
            self::assertSame($readOnly, \array_key_exists('removeNewlines', $projectConfig->settings));
            self::assertTrue($migration->up());
            self::assertSame($formatting, json_decode((string) DB::table('freeform_export_profiles')->where('id', 8)->value('formatting'), true));
        } finally {
            Schema::dropIfExists('freeform_export_settings');
            Schema::dropIfExists('freeform_export_profiles');
            Schema::dropIfExists('users');
            ob_end_clean();
        }
    }

    public function testMigrationSeedsAllProfilesAndUsersWithoutLosingFieldSelectionsOrOverwritingPreferences(): void
    {
        Schema::dropIfExists('freeform_export_settings');
        Schema::dropIfExists('freeform_export_profiles');
        Schema::dropIfExists('users');
        Schema::create('users', static function ($table): void {
            $table->integer('id')->primary();
        });
        Schema::create('freeform_export_profiles', static function ($table): void {
            $table->integer('id')->primary();
            $table->text('formatting')->nullable();
        });
        Schema::create('freeform_export_settings', static function ($table): void {
            $table->increments('id');
            $table->integer('userId');
            $table->text('setting')->nullable();
            $table->text('formatting')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid')->nullable();
        });
        for ($id = 1; $id <= 405; ++$id) {
            DB::table('users')->insert(['id' => $id]);
        }
        $chosen = array_replace(ExportFormatting::DEFAULTS, ['headings' => 'handles']);
        DB::table('freeform_export_profiles')->insert(['id' => 1, 'formatting' => null]);
        DB::table('freeform_export_profiles')->insert(['id' => 2, 'formatting' => json_encode($chosen)]);
        $fields = json_encode([12 => ['email' => ['label' => 'Email', 'checked' => false]]]);
        DB::table('freeform_export_settings')->insert(['userId' => 1, 'setting' => $fields]);
        DB::table('freeform_export_settings')->insert(['userId' => 2, 'setting' => '{}', 'formatting' => json_encode($chosen)]);

        try {
            $legacy = ['exportLabels' => 'false', 'removeNewlines' => 'true', 'exportTrackedUrlParameters' => 'true'];
            ExportFormattingUpgrade::seed(null, $legacy);
            $expected = ExportFormatting::fromLegacySettings($legacy);
            self::assertSame(405, DB::table('freeform_export_settings')->count());
            self::assertSame($expected, json_decode(DB::table('freeform_export_settings')->where('userId', 405)->value('formatting'), true));
            self::assertSame($fields, DB::table('freeform_export_settings')->where('userId', 1)->value('setting'));
            self::assertSame($chosen, json_decode(DB::table('freeform_export_settings')->where('userId', 2)->value('formatting'), true));
            self::assertSame($expected, json_decode(DB::table('freeform_export_profiles')->where('id', 1)->value('formatting'), true));
            self::assertSame($chosen, json_decode(DB::table('freeform_export_profiles')->where('id', 2)->value('formatting'), true));
            ExportFormattingUpgrade::seed(null, []);
            self::assertSame(405, DB::table('freeform_export_settings')->count());
            self::assertSame($expected, json_decode(DB::table('freeform_export_profiles')->where('id', 1)->value('formatting'), true));
        } finally {
            Schema::dropIfExists('freeform_export_settings');
            Schema::dropIfExists('freeform_export_profiles');
            Schema::dropIfExists('users');
        }
    }
}
