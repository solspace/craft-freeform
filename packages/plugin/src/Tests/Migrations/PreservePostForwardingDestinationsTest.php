<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\migrations\m261231_143000_PreserveExistingPostForwardingDestinations;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261231_143000_PreserveExistingPostForwardingDestinations::class)]
final class PreservePostForwardingDestinationsTest extends TestCase
{
    use UsesCraft6Container;

    public function testBackfillsCurrentDestinationsAndDoesNotReapproveANewerForm(): void
    {
        $this->createTables(false);
        $forms = DB::table('freeform_forms');
        $forms->insert([['id' => 1], ['id' => 2]]);
        DB::table('freeform_forms_integrations')->insert([
            'id' => 1, 'formId' => 2, 'integrationId' => 5, 'metadata' => json_encode(['url' => 'https://override.example/']),
        ]);

        $migration = new m261231_143000_PreserveExistingPostForwardingDestinations();
        self::assertTrue($migration->safeUp());
        $forms->insert(['id' => 3]);
        self::assertTrue($migration->safeUp());

        self::assertSame([5, 5, null], $forms->orderBy('id')->pluck('advancedPostForwardingIntegrationId')->all());
        self::assertSame([
            PostForwardingUrlPolicy::approvalHash(1, 5, 'https://receiver.example/'),
            PostForwardingUrlPolicy::approvalHash(2, 5, 'https://override.example/'),
            null,
        ], $forms->orderBy('id')->pluck('advancedPostForwardingUrlHash')->all());
    }

    public function testRespectsApprovalsAlreadyReviewedOnV5(): void
    {
        $this->createTables(true);
        $forms = DB::table('freeform_forms');
        $forms->insert([
            ['id' => 1, 'advancedPostForwardingIntegrationId' => 5],
            ['id' => 2, 'advancedPostForwardingIntegrationId' => null],
        ]);

        self::assertTrue((new m261231_143000_PreserveExistingPostForwardingDestinations())->safeUp());
        self::assertNotNull($forms->where('id', 1)->value('advancedPostForwardingUrlHash'));
        self::assertNull($forms->where('id', 2)->value('advancedPostForwardingUrlHash'));
    }

    private function createTables(bool $legacy): void
    {
        Schema::create('freeform_forms', static function (Blueprint $table) use ($legacy): void {
            $table->id();
            $table->dateTime('dateTrashed')->nullable();
            if ($legacy) {
                $table->integer('advancedPostForwardingIntegrationId')->nullable();
            }
        });
        Schema::create('freeform_integrations', static function (Blueprint $table): void {
            $table->id();
            $table->string('class');
            $table->boolean('enabled');
            $table->text('metadata');
        });
        Schema::create('freeform_forms_integrations', static function (Blueprint $table): void {
            $table->id();
            $table->integer('formId');
            $table->integer('integrationId');
            $table->text('metadata');
        });
        DB::table('freeform_integrations')->insert([
            'id' => 5, 'class' => PostForwarding::class, 'enabled' => true,
            'metadata' => json_encode(['enabledByDefault' => true, 'url' => 'https://receiver.example/']),
        ]);
    }
}
