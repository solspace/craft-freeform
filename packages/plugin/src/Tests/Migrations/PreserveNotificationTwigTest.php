<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261230_173000_PreserveExistingNotificationTwig;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261230_173000_PreserveExistingNotificationTwig::class)]
class PreserveNotificationTwigTest extends TestCase
{
    use UsesCraft6Container;

    public function testLegacySharedTemplatesAndWrappersKeepTheirSourceAndNewRowsAreRestricted(): void
    {
        Schema::create('freeform_notification_templates', static function (Blueprint $table): void {
            $table->id();
            $table->integer('formId')->nullable();
            $table->text('bodyHtml');
        });
        Schema::create('freeform_notification_template_wrappers', static function (Blueprint $table): void {
            $table->id();
            $table->text('content');
        });

        $templates = DB::table('freeform_notification_templates');
        $wrappers = DB::table('freeform_notification_template_wrappers');
        $source = '<p>{{ form.name }}</p>';
        $combined = '<main>{{ emailBody }}</main>';
        $templates->insert([['formId' => null, 'bodyHtml' => $source], ['formId' => 4, 'bodyHtml' => $source]]);
        $wrappers->insert(['content' => $combined]);

        $migration = new m261230_173000_PreserveExistingNotificationTwig();
        self::assertTrue($migration->safeUp());
        $templates->insert(['formId' => null, 'bodyHtml' => $source]);
        $wrappers->insert(['content' => $combined]);
        self::assertTrue($migration->safeUp());

        self::assertSame([1, 0, 0], $templates->orderBy('id')->pluck('allowAdvancedTwig')->map(intval(...))->all());
        self::assertSame([1, 0], $wrappers->orderBy('id')->pluck('allowAdvancedTwig')->map(intval(...))->all());
        self::assertSame([$source, $source, $source], $templates->orderBy('id')->pluck('bodyHtml')->all());
        self::assertSame([$combined, $combined], $wrappers->orderBy('id')->pluck('content')->all());
    }
}
