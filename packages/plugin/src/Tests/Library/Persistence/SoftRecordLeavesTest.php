<?php

namespace Solspace\Freeform\Tests\Library\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Library\Persistence\SoftRecordQuery;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Records\FavoriteFieldRecord;
use Solspace\Freeform\Records\FieldTypeGroupRecord;
use Solspace\Freeform\Records\SoftFavoriteFieldRecord;
use Solspace\Freeform\Records\SoftFieldTypeGroupRecord;
use Solspace\Freeform\Records\SoftStatusRecord;
use Solspace\Freeform\Records\SoftSubmissionNoteRecord;
use Solspace\Freeform\Records\SoftUnfinalizedFileRecord;
use Solspace\Freeform\Records\StatusRecord;
use Solspace\Freeform\Records\SubmissionNoteRecord;
use Solspace\Freeform\Records\UnfinalizedFileRecord;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * Integration + contract checks for the 5 SoftRecord leaves.
 */
#[CoversClass(SoftRecord::class)]
#[CoversClass(SoftRecordQuery::class)]
class SoftRecordLeavesTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        if (!EloquentFlags::isSupported() || !class_exists(DB::class)) {
            $this->markTestSkipped('Craft 6 Eloquent stack not available.');
        }

        Model::setConnectionResolver(app('db'));
        Model::setEventDispatcher(app('events'));
        SoftStatusRecord::clearBootedModels();
        SoftFavoriteFieldRecord::clearBootedModels();
        SoftFieldTypeGroupRecord::clearBootedModels();
        SoftSubmissionNoteRecord::clearBootedModels();
        SoftUnfinalizedFileRecord::clearBootedModels();

        $schema = DB::connection()->getSchemaBuilder();

        $schema->create(SoftUnfinalizedFileRecord::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('uid');
            $table->integer('assetId');
            $table->string('formToken')->nullable();
            $table->string('fieldHandle')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
        });

        $schema->create(SoftFavoriteFieldRecord::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('uid');
            $table->integer('userId')->nullable();
            $table->string('label')->nullable();
            $table->string('type')->nullable();
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
        });

        $schema->create(SoftFieldTypeGroupRecord::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('uid');
            $table->string('color')->nullable();
            $table->string('label')->nullable();
            $table->longText('types')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
        });
    }

    protected function tearDown(): void
    {
        if (EloquentFlags::isSupported()) {
            $schema = DB::connection()->getSchemaBuilder();
            $schema->dropIfExists(SoftUnfinalizedFileRecord::TABLE);
            $schema->dropIfExists(SoftFavoriteFieldRecord::TABLE);
            $schema->dropIfExists(SoftFieldTypeGroupRecord::TABLE);
            Model::unsetConnectionResolver();
            Model::unsetEventDispatcher();
        }
    }

    public function testSoftAvailableRespectsEloquentOffAcrossAllFiveLeaves(): void
    {
        $previousAll = getenv(EloquentFlags::ENV_ALL);
        putenv(EloquentFlags::ENV_ALL.'=0');

        try {
            self::assertFalse(StatusRecord::softAvailable());
            self::assertFalse(FavoriteFieldRecord::softAvailable());
            self::assertFalse(FieldTypeGroupRecord::softAvailable());
            self::assertFalse(SubmissionNoteRecord::softAvailable());
            self::assertFalse(UnfinalizedFileRecord::softAvailable());
        } finally {
            false === $previousAll || null === $previousAll
                ? putenv(EloquentFlags::ENV_ALL)
                : putenv(EloquentFlags::ENV_ALL.'='.$previousAll);
        }
    }

    public function testSoftRecordFindAllCountAndErrorSummary(): void
    {
        $a = new SoftUnfinalizedFileRecord();
        $a->assetId = 101;
        $a->fieldHandle = 'resume';
        self::assertTrue($a->save(false));

        $b = new SoftUnfinalizedFileRecord();
        $b->assetId = 202;
        $b->fieldHandle = 'avatar';
        self::assertTrue($b->save(false));

        $found = SoftUnfinalizedFileRecord::findAll(['assetId' => [101, 202]]);
        self::assertCount(2, $found);
        self::assertSame(2, SoftUnfinalizedFileRecord::find()->count());

        $b->addError('label', 'First error');
        $b->addError('label', 'Second error');
        self::assertSame(['First error'], $b->getErrorSummary(false));
        self::assertSame(['First error', 'Second error'], $b->getErrorSummary(true));
    }

    public function testSoftRelationKeepsUidKeysWhenIndexingResults(): void
    {
        $first = new SoftUnfinalizedFileRecord();
        $first->assetId = 101;
        self::assertTrue($first->save(false));

        $second = new SoftUnfinalizedFileRecord();
        $second->assetId = 101;
        self::assertTrue($second->save(false));

        $related = $first->hasMany(SoftUnfinalizedFileRecord::class, ['assetId' => 'assetId'])->indexBy('uid')->all();

        self::assertCount(2, $related);
        self::assertSame($first->id, $related[$first->uid]->id);
        self::assertSame($second->id, $related[$second->uid]->id);
    }

    public function testSoftStatusCreateAndJsonMutators(): void
    {
        $status = SoftStatusRecord::create();
        self::assertContains($status->color, StatusRecord::getAllowedColors());

        $favorite = new SoftFavoriteFieldRecord();
        $favorite->userId = 1;
        $favorite->label = 'Email Fav';
        $favorite->type = 'Email';
        $favorite->metadata = ['label' => 'Email Fav', 'handle' => 'emailFav'];
        self::assertTrue($favorite->save());
        self::assertSame('{"label":"Email Fav","handle":"emailFav"}', $favorite->metadata);

        $group = new SoftFieldTypeGroupRecord();
        $group->label = 'Text';
        $group->color = '#007add';
        $group->types = ['TextField', 'EmailField'];
        self::assertTrue($group->save(false));
        self::assertSame('["TextField","EmailField"]', $group->types);
    }
}
