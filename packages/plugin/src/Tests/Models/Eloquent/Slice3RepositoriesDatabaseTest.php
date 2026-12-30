<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldModel;
use Solspace\Freeform\Models\Eloquent\FavoriteFieldRepository;
use Solspace\Freeform\Models\Eloquent\FormGroupEntryModel;
use Solspace\Freeform\Models\Eloquent\FormGroupModel;
use Solspace\Freeform\Models\Eloquent\FormGroupRepository;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateModel;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateRepository;
use Solspace\Freeform\Models\Eloquent\NotificationWrapperModel;
use Solspace\Freeform\Models\Eloquent\NotificationWrapperRepository;
use Solspace\Freeform\Models\Eloquent\StatusModel;
use Solspace\Freeform\Models\Eloquent\StatusRepository;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * Statuses, form groups, notification wrappers and favorite fields (plus the
 * notification template write helpers) against in-memory SQLite.
 */
#[CoversClass(StatusRepository::class)]
#[CoversClass(StatusModel::class)]
#[CoversClass(FormGroupRepository::class)]
#[CoversClass(FormGroupModel::class)]
#[CoversClass(FormGroupEntryModel::class)]
#[CoversClass(NotificationWrapperRepository::class)]
#[CoversClass(NotificationWrapperModel::class)]
#[CoversClass(FavoriteFieldRepository::class)]
#[CoversClass(FavoriteFieldModel::class)]
#[CoversClass(NotificationTemplateRepository::class)]
class Slice3RepositoriesDatabaseTest extends TestCase
{
    use UsesCraft6Container;

    private const MODELS = [
        StatusModel::class,
        FormGroupModel::class,
        FormGroupEntryModel::class,
        NotificationWrapperModel::class,
        FavoriteFieldModel::class,
        NotificationTemplateModel::class,
    ];

    protected function setUp(): void
    {
        if (!EloquentFlags::isSupported() || !trait_exists(UsesCraft6Container::class)) {
            $this->markTestSkipped('Craft 6 Eloquent stack not available.');
        }

        Model::setConnectionResolver(app('db'));
        Model::setEventDispatcher(app('events'));
        foreach (self::MODELS as $class) {
            $class::clearBootedModels();
        }

        $schema = DB::connection()->getSchemaBuilder();

        $schema->create(StatusModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('handle');
            $table->string('color', 30)->nullable();
            $table->integer('sortOrder')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });

        $schema->create(FormGroupModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('siteId');
            $table->string('label')->nullable();
            $table->integer('order');
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });

        $schema->create(FormGroupEntryModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('groupId');
            $table->integer('formId');
            $table->integer('order');
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });

        $schema->create(NotificationWrapperModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('handle');
            $table->text('description')->nullable();
            $table->longText('content');
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });

        $schema->create(FavoriteFieldModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('userId')->nullable();
            $table->string('label');
            $table->string('type');
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });

        $schema->create(NotificationTemplateModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('formId')->nullable();
            $table->integer('wrapperId')->nullable();
            $table->text('pdfTemplateIds')->nullable();
            $table->string('name');
            $table->string('handle');
            $table->string('subject');
            $table->text('description')->nullable();
            $table->string('fromName');
            $table->string('fromEmail');
            $table->string('replyToName')->nullable();
            $table->string('replyToEmail')->nullable();
            $table->string('cc')->nullable();
            $table->string('bcc')->nullable();
            $table->text('bodyHtml')->nullable();
            $table->text('bodyText')->nullable();
            $table->boolean('autoText')->default(true);
            $table->boolean('includeAttachments')->nullable()->default(true);
            $table->string('presetAssets')->nullable();
            $table->integer('sortOrder')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });
    }

    protected function tearDown(): void
    {
        if (EloquentFlags::isSupported()) {
            $schema = DB::connection()->getSchemaBuilder();
            foreach (self::MODELS as $class) {
                $schema->dropIfExists($class::TABLE);
            }

            Model::unsetConnectionResolver();
            Model::unsetEventDispatcher();
            foreach (self::MODELS as $class) {
                $class::clearBootedModels();
            }
        }
    }

    public function testStatusRowsAreOrderedBySortOrderAndMatchTheLegacySelect(): void
    {
        $c = StatusModel::create(['name' => 'Closed', 'handle' => 'closed', 'color' => 'red', 'sortOrder' => 3]);
        $a = StatusModel::create(['name' => 'Pending', 'handle' => 'pending', 'color' => 'green', 'sortOrder' => 1]);
        $b = StatusModel::create(['name' => 'Approved', 'handle' => 'approved', 'sortOrder' => 2]);

        self::assertNotEmpty($a->uid, 'uid is generated on save');

        $repository = new StatusRepository();

        $rows = $repository->allRows();
        self::assertSame([$a->id, $b->id, $c->id], array_column($rows, 'id'));
        self::assertSame(StatusRepository::ROW_COLUMNS, array_keys($rows[0]));
        self::assertSame('pending', $rows[0]['handle']);
        self::assertSame(1, $rows[0]['sortOrder']);
        self::assertNull($rows[1]['color']);

        self::assertSame($b->id, $repository->findRowById($b->id)['id']);
        self::assertNull($repository->findRowById(9999));
        self::assertSame($c->id, $repository->findRowByHandle('closed')['id']);
        self::assertNull($repository->findRowByHandle('nope'));

        // Ordered by name: Approved, Closed, Pending.
        self::assertSame([$b->id, $c->id, $a->id], $repository->allIds());
        self::assertSame(3, $repository->maxSortOrder());
    }

    public function testStatusMaxSortOrderIsZeroWhenEmpty(): void
    {
        $repository = new StatusRepository();

        self::assertSame(0, $repository->maxSortOrder());
        self::assertSame([], $repository->allRows());
        self::assertSame([], $repository->allIds());
    }

    public function testFormGroupsForSiteCarryFormIdsOnlyWhenTheyHaveEntries(): void
    {
        $second = FormGroupModel::create(['siteId' => 1, 'label' => 'Second', 'order' => 2]);
        $first = FormGroupModel::create(['siteId' => 1, 'label' => 'First', 'order' => 1]);
        $empty = FormGroupModel::create(['siteId' => 1, 'label' => 'Empty', 'order' => 3]);
        $otherSite = FormGroupModel::create(['siteId' => 2, 'label' => 'Other', 'order' => 1]);

        FormGroupEntryModel::create(['groupId' => $first->id, 'formId' => 11, 'order' => 1]);
        FormGroupEntryModel::create(['groupId' => $first->id, 'formId' => 12, 'order' => 2]);
        FormGroupEntryModel::create(['groupId' => $second->id, 'formId' => 13, 'order' => 1]);
        FormGroupEntryModel::create(['groupId' => $otherSite->id, 'formId' => 99, 'order' => 1]);

        $repository = new FormGroupRepository();

        $groups = $repository->groupsForSite(1);
        self::assertSame([$first->id, $second->id, $empty->id], array_column($groups, 'id'));
        self::assertSame('First', $groups[0]['label']);
        self::assertSame([11, 12], $groups[0]['formIds']);
        self::assertSame([13], $groups[1]['formIds']);
        self::assertArrayNotHasKey('formIds', $groups[2], 'groups without entries have no formIds key (legacy shape)');
        self::assertSame($first->uid, $groups[0]['uid']);
        self::assertSame(1, $groups[0]['siteId']);
        self::assertSame(1, $groups[0]['order']);

        self::assertSame([$otherSite->id], array_column($repository->groupsForSite(2), 'id'));
        self::assertSame([], $repository->groupsForSite(3));
    }

    public function testFormGroupEntriesRelationIsOrdered(): void
    {
        $group = FormGroupModel::create(['siteId' => 1, 'label' => 'G', 'order' => 1]);
        FormGroupEntryModel::create(['groupId' => $group->id, 'formId' => 5, 'order' => 2]);
        FormGroupEntryModel::create(['groupId' => $group->id, 'formId' => 4, 'order' => 1]);

        self::assertSame([4, 5], $group->entries->pluck('formId')->all());
    }

    public function testWrapperRowsAndLookup(): void
    {
        $a = NotificationWrapperModel::create(['name' => 'A', 'handle' => 'a', 'content' => '{{ content }}', 'description' => 'desc']);
        $b = NotificationWrapperModel::create(['name' => 'B', 'handle' => 'b', 'content' => '<b>{{ content }}</b>']);

        $repository = new NotificationWrapperRepository();

        $rows = $repository->allRows();
        self::assertSame([$a->id, $b->id], array_column($rows, 'id'));
        self::assertSame(NotificationWrapperRepository::ROW_COLUMNS, array_keys($rows[0]));
        self::assertSame('desc', $rows[0]['description']);
        self::assertNull($rows[1]['description']);
        self::assertSame($a->uid, $rows[0]['uid']);

        self::assertSame('<b>{{ content }}</b>', $repository->findRowById($b->id)['content']);
        self::assertNull($repository->findRowById(9999));
    }

    public function testFavoriteRowsKeepMetadataAsJsonAndCount(): void
    {
        $a = FavoriteFieldModel::create(['userId' => 1, 'label' => 'Email', 'type' => 'A\Email', 'metadata' => '{"handle":"email"}']);
        $b = FavoriteFieldModel::create(['label' => 'Text', 'type' => 'A\Text']);

        $repository = new FavoriteFieldRepository();

        self::assertSame(2, $repository->count());

        $rows = $repository->allRows();
        self::assertSame([$a->id, $b->id], array_column($rows, 'id'));
        self::assertSame(FavoriteFieldRepository::ROW_COLUMNS, array_keys($rows[0]));
        self::assertSame('{"handle":"email"}', $rows[0]['metadata']);
        self::assertSame(1, $rows[0]['userId']);
        self::assertNull($rows[1]['userId']);
        self::assertNull($rows[1]['metadata']);
        self::assertSame($a->uid, $rows[0]['uid']);
    }

    public function testNotificationTemplateWriteHelpersRoundTrip(): void
    {
        $repository = new NotificationTemplateRepository();

        $created = $repository->createRow([
            'name' => 'Welcome', 'handle' => 'welcome', 'subject' => 'Hi', 'fromName' => 'F', 'fromEmail' => 'f@example.test',
            'bodyHtml' => '<p>Hi</p>', 'id' => 999, 'uid' => 'forced', 'bogus' => 'x',
        ]);

        self::assertSame(NotificationTemplateRepository::ROW_COLUMNS, array_keys($created));
        self::assertNotSame(999, $created['id'], 'id is not mass-assignable');
        self::assertNotSame('forced', $created['uid'], 'uid is generated');
        self::assertNotEmpty($created['uid']);
        self::assertTrue($created['autoText']);
        self::assertTrue($created['includeAttachments']);
        self::assertNull($created['formId']);
        self::assertSame($created, $repository->findRowById($created['id']));

        $updated = $repository->updateRow($created['id'], ['subject' => 'Changed', 'autoText' => false, 'wrapperId' => 4, 'uid' => 'nope']);
        self::assertSame('Changed', $updated['subject']);
        self::assertFalse($updated['autoText']);
        self::assertSame(4, $updated['wrapperId']);
        self::assertSame($created['uid'], $updated['uid']);
        self::assertSame('welcome', $updated['handle'], 'untouched columns are kept');

        self::assertNull($repository->updateRow(9999, ['subject' => 'x']));

        self::assertTrue($repository->deleteById($created['id']));
        self::assertFalse($repository->deleteById($created['id']));
        self::assertNull($repository->findRowById($created['id']));
    }

    public function testNotificationTemplateImportKeepsTheExplicitUid(): void
    {
        $repository = new NotificationTemplateRepository();
        $uid = '97d89178-a34e-489e-aeb9-ec6778a7446d';
        $created = $repository->createRow([
            'name' => 'Imported', 'handle' => 'imported', 'subject' => 'Hi', 'fromName' => 'F', 'fromEmail' => 'f@example.test',
            'bodyHtml' => '<p>Hi</p>', 'uid' => 'forced',
        ], importUid: $uid);

        self::assertSame($uid, $created['uid']);
    }
}
