<?php

namespace Solspace\Freeform\Tests\Migrations;

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261116_173000_ConsolidateErrorAlertsAndRemoveNotices;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261116_173000_ConsolidateErrorAlertsAndRemoveNotices::class)]
class ConsolidateErrorAlertsAndRemoveNoticesTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([false, '5.18.4', ''])]
    #[TestWith([false, '6.0.0', 'craft_'])]
    #[TestWith([false, null, ''])]
    #[TestWith([true, '5.18.4', 'craft_'])]
    #[TestWith([false, '6.0.1', ''])]
    public function testUpgradePreservesRecipientsAndUnrelatedSettingsWhileDroppingOnlyFeedTables(bool $readOnly, ?string $incomingSchema, string $prefix): void
    {
        config(['database.connections.testing.prefix' => $prefix]);
        DB::purge('testing');
        Schema::create('freeform_feeds', static function (Blueprint $table): void {
            $table->integer('id', true);
        });
        Schema::create('freeform_feed_messages', static function (Blueprint $table): void {
            $table->integer('id', true);
            $table->integer('feedId')->references('id')->on('freeform_feeds');
        });
        DB::table('freeform_feeds')->insert(['id' => 1]);
        DB::table('freeform_feed_messages')->insert(['id' => 1, 'feedId' => 1]);
        Schema::create('freeform_forms', static function (Blueprint $table): void {
            $table->integer('id', true);
        });
        $stored = ['errorNotificationRecipients' => 'ops@example.test, shared@example.test', 'alertNotificationRecipients' => 'SHARED@example.test, mail@example.test', 'displayFeed' => 'true', 'badgeType' => 'all', 'sessionContextSecret' => 'preserve-key', 'pluginName' => 'Custom name'];
        $original = $stored;
        $config = $this->getMockBuilder(ProjectConfig::class)->disableOriginalConstructor()->onlyMethods(['get', 'set'])->getMock();
        $config->readOnly = $readOnly;
        $config->method('get')->willReturnCallback(static function (?string $path = null, bool $external = false) use (&$stored, $incomingSchema) {
            return $external ? $incomingSchema : $stored;
        });
        $writable = !$readOnly && (null === $incomingSchema || version_compare($incomingSchema, '6.0.1', '<'));
        $config->expects($writable ? self::once() : self::never())->method('set')->willReturnCallback(static function ($path, $settings) use (&$stored): bool {
            self::assertSame('plugins.freeform.settings', $path);
            $stored = $settings;

            return true;
        });
        app()->instance(ProjectConfig::class, $config);
        ob_start();

        try {
            $migration = new m261116_173000_ConsolidateErrorAlertsAndRemoveNotices();
            self::assertTrue($migration->up());
            self::assertTrue($migration->up());
            self::assertFalse(Schema::hasTable('freeform_feed_messages'));
            self::assertFalse(Schema::hasTable('freeform_feeds'));
            self::assertTrue(Schema::hasTable('freeform_forms'));
            if (!$writable) {
                self::assertSame($original, $stored);
            }
            $effective = (new Settings($stored))->toArray();
            self::assertSame('ops@example.test, shared@example.test, mail@example.test', $effective['errorNotificationRecipients']);
            self::assertArrayNotHasKey('alertNotificationRecipients', $effective);
            self::assertArrayNotHasKey('displayFeed', $effective);
            self::assertSame('errors', $effective['badgeType']);
            self::assertSame('preserve-key', $effective['sessionContextSecret']);
            self::assertSame('Custom name', $effective['pluginName']);
        } finally {
            Schema::dropIfExists('freeform_feed_messages');
            Schema::dropIfExists('freeform_feeds');
            Schema::dropIfExists('freeform_forms');
            ob_end_clean();
        }
    }
}
