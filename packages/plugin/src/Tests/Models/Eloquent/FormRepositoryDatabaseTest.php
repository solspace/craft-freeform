<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\FormModel;
use Solspace\Freeform\Models\Eloquent\FormRepository;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * Integration against in-memory SQLite (Craft 6 vendor only; skipped on Craft 5).
 */
#[CoversClass(FormRepository::class)]
#[CoversClass(FormModel::class)]
class FormRepositoryDatabaseTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        if (!FormRepository::isSupported() || !class_exists(DB::class) || !trait_exists(UsesCraft6Container::class)) {
            $this->markTestSkipped('Craft 6 Eloquent stack not available.');
        }

        Model::setConnectionResolver(app('db'));
        // HasUid hooks into the `saving` model event, which needs the container's dispatcher (set by Craft 6 at boot).
        Model::setEventDispatcher(app('events'));
        FormModel::clearBootedModels();

        DB::connection()->getSchemaBuilder()->create(FormModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('uid');
            $table->string('type');
            $table->string('name');
            $table->string('handle');
            $table->integer('spamBlockCount')->default(0);
            $table->longText('metadata')->nullable();
            $table->integer('advancedPostForwardingIntegrationId')->nullable();
            $table->string('advancedPostForwardingUrlHash', 64)->nullable();
            $table->integer('order')->nullable();
            $table->integer('createdByUserId')->nullable();
            $table->integer('updatedByUserId')->nullable();
            $table->dateTime('dateArchived')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
        });
    }

    protected function tearDown(): void
    {
        if (FormRepository::isSupported()) {
            DB::connection()->getSchemaBuilder()->dropIfExists(FormModel::TABLE);
            Model::unsetConnectionResolver();
            Model::unsetEventDispatcher();
            FormModel::clearBootedModels();
        }
    }

    public function testRoundTripAndLegacyRowShape(): void
    {
        $a = FormModel::create(['type' => 'T', 'name' => 'B form', 'handle' => 'b', 'order' => 2, 'metadata' => '{"x":1}']);
        $b = FormModel::create(['type' => 'T', 'name' => 'A form', 'handle' => 'a', 'order' => 1]);

        self::assertNotEmpty($a->uid, 'uid is generated on save');
        self::assertSame(0, $a->spamBlockCount);

        $repository = new FormRepository();

        $row = $repository->findRowById($a->id);
        self::assertSame(FormRepository::ROW_COLUMNS, array_keys($row));
        self::assertSame($a->id, $row['id']);
        self::assertSame('{"x":1}', $row['metadata']);
        self::assertSame($a->uid, $row['uid']);
        self::assertIsString($row['dateCreated']);

        self::assertSame($b->id, $repository->findRowByHandle('a')['id']);
        self::assertNull($repository->findRowById(9999));
        self::assertNull($repository->findRowByHandle('nope'));

        self::assertSame([$b->id, $a->id], array_column($repository->allRows(), 'id'));
    }

    public function testExcludeArchived(): void
    {
        FormModel::create(['type' => 'T', 'name' => 'Live', 'handle' => 'live', 'order' => 1]);
        FormModel::create(['type' => 'T', 'name' => 'Gone', 'handle' => 'gone', 'order' => 2, 'dateArchived' => '2026-01-01 00:00:00']);

        $repository = new FormRepository();

        self::assertCount(2, $repository->allRows());
        self::assertSame(['live'], array_column($repository->allRows(true), 'handle'));
    }
}
