<?php

namespace Solspace\Freeform\Tests\Migrations;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\PayloadContextUpgrade;
use Solspace\Freeform\migrations\m261116_192000_UseEncryptedPayloadContext;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class PayloadContextUpgradeTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['session', false])]
    #[TestWith(['database', false])]
    #[TestWith(['payload', false])]
    #[TestWith(['database', true])]
    public function testUpgradeRemovesOnlyTransientSessionStorageAndPreservesSavedFormsAndEncryptionKey(string $mode, bool $readOnly): void
    {
        Schema::create('freeform_session_context', static function (Blueprint $table): void {
            $table->integer('id', true);
        });
        Schema::create('freeform_saved_forms', static function (Blueprint $table): void {
            $table->integer('id', true);
            $table->text('payload')->nullable();
        });
        DB::table('freeform_saved_forms')->insert(['id' => 1, 'payload' => 'saved-progress']);

        $stored = ['sessionContext' => $mode, 'sessionContextCount' => 20, 'sessionContextTimeToLiveMinutes' => 45, 'sessionEntryTTL' => 30, 'sessionEntryMaxCount' => 10, 'sessionContextSecret' => 'existing-key', 'saveFormTtl' => 60];
        $original = $stored;
        $config = $this->getMockBuilder(ProjectConfig::class)->disableOriginalConstructor()->onlyMethods(['get', 'set'])->getMock();
        $config->readOnly = $readOnly;
        $config->method('get')->willReturnCallback(static function (?string $path = null, bool $external = false) use (&$stored) {
            return $external ? '6.0.5' : $stored;
        });
        $config->expects($readOnly ? self::never() : self::once())->method('set')->willReturnCallback(static function ($path, $value) use (&$stored): bool {
            $stored = $value;

            return true;
        });
        app()->instance(ProjectConfig::class, $config);
        ob_start();

        try {
            $migration = new m261116_192000_UseEncryptedPayloadContext();
            self::assertTrue($migration->up());
            self::assertTrue($migration->up());
            self::assertFalse(Schema::hasTable('freeform_session_context'));
            self::assertSame('saved-progress', DB::table('freeform_saved_forms')->where('id', 1)->value('payload'));
            if ($readOnly) {
                self::assertSame($original, $stored);
            }
            $effective = (new Settings($stored))->toArray();
            foreach (PayloadContextUpgrade::RETIRED_KEYS as $key) {
                self::assertArrayNotHasKey($key, $effective);
            }
            self::assertSame('existing-key', $effective['sessionContextSecret']);
            self::assertSame(60, $effective['saveFormTtl']);
        } finally {
            Schema::dropIfExists('freeform_session_context');
            Schema::dropIfExists('freeform_saved_forms');
            ob_end_clean();
        }
    }
}
