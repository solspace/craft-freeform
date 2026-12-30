<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261230_190000_PreserveRedirectTwigSettings;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261230_190000_PreserveRedirectTwigSettings::class)]
class PreserveRedirectTwigSettingsTest extends TestCase
{
    use UsesCraft6Container;

    public function testMigratesSavedReturnUrlsAndTranslatedResumeRedirectsWithoutApprovingNewForms(): void
    {
        Schema::create('freeform_forms', static function (Blueprint $table): void {
            $table->id();
            $table->text('metadata');
        });
        Schema::create('freeform_forms_pages', static function (Blueprint $table): void {
            $table->id();
            $table->integer('formId');
            $table->string('uid');
            $table->text('metadata');
        });
        Schema::create('freeform_forms_translations', static function (Blueprint $table): void {
            $table->id();
            $table->integer('formId');
            $table->text('translations');
        });

        $dynamic = 'https://{{ form.handle }}.example.test/thanks';
        $forms = DB::table('freeform_forms');
        $forms->insert([
            ['id' => 1, 'metadata' => json_encode(['behavior' => ['returnUrl' => $dynamic]])],
            ['id' => 2, 'metadata' => '{}'],
        ]);
        DB::table('freeform_forms_pages')->insert(['formId' => 2, 'uid' => 'page', 'metadata' => '{"buttons":{"saveRedirectUrl":"/resume/{token}"}}']);
        DB::table('freeform_forms_translations')->insert(['formId' => 2, 'translations' => json_encode([
            'pages' => ['page' => ['saveRedirectUrl' => '/reprendre/{{ form.handle|upper }}']],
        ])]);

        $migration = new m261230_190000_PreserveRedirectTwigSettings();
        self::assertTrue($migration->safeUp());
        $forms->insert(['id' => 3, 'metadata' => json_encode(['behavior' => ['returnUrl' => $dynamic]])]);
        self::assertTrue($migration->safeUp());

        self::assertSame([1, 0, 0], $forms->orderBy('id')->pluck('allowAdvancedReturnUrlTwig')->map(intval(...))->all());
        self::assertSame([0, 1, 0], $forms->orderBy('id')->pluck('allowAdvancedSaveRedirectTwig')->map(intval(...))->all());
        self::assertSame([hash('sha256', $dynamic), null, null], $forms->orderBy('id')->pluck('legacyReturnUrlSource')->all());
    }
}
