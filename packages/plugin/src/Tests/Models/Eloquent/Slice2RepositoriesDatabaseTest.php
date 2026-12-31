<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Models\Eloquent\FormFieldModel;
use Solspace\Freeform\Models\Eloquent\FormFieldRepository;
use Solspace\Freeform\Models\Eloquent\IntegrationModel;
use Solspace\Freeform\Models\Eloquent\IntegrationRepository;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateModel;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateRepository;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * Notification templates, integrations and form fields against in-memory
 * SQLite.
 */
#[CoversClass(NotificationTemplateRepository::class)]
#[CoversClass(NotificationTemplateModel::class)]
#[CoversClass(IntegrationRepository::class)]
#[CoversClass(IntegrationModel::class)]
#[CoversClass(FormFieldRepository::class)]
#[CoversClass(FormFieldModel::class)]
class Slice2RepositoriesDatabaseTest extends TestCase
{
    use UsesCraft6Container;

    private const ROWS_TABLE = 'freeform_forms_rows';

    protected function setUp(): void
    {
        if (!EloquentFlags::isSupported() || !trait_exists(UsesCraft6Container::class)) {
            $this->markTestSkipped('Craft 6 Eloquent stack not available.');
        }

        Model::setConnectionResolver(app('db'));
        Model::setEventDispatcher(app('events'));
        foreach ([NotificationTemplateModel::class, IntegrationModel::class, FormFieldModel::class] as $class) {
            $class::clearBootedModels();
        }

        $schema = DB::connection()->getSchemaBuilder();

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

        $schema->create(IntegrationModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->boolean('enabled')->nullable()->default(true);
            $table->boolean('legacy')->nullable()->default(false);
            $table->boolean('connectionEstablished')->nullable()->default(false);
            $table->boolean('allowAdvancedSlackTwig')->default(false);
            $table->string('name');
            $table->string('handle');
            $table->string('type');
            $table->string('class')->nullable();
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });

        $schema->create(self::ROWS_TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('uid');
        });

        $schema->create(FormFieldModel::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('formId');
            $table->string('type');
            $table->longText('metadata')->nullable();
            $table->integer('rowId')->nullable();
            $table->integer('order')->nullable();
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid');
        });
    }

    protected function tearDown(): void
    {
        if (EloquentFlags::isSupported()) {
            $schema = DB::connection()->getSchemaBuilder();
            foreach ([FormFieldModel::TABLE, self::ROWS_TABLE, IntegrationModel::TABLE, NotificationTemplateModel::TABLE] as $table) {
                $schema->dropIfExists($table);
            }

            Model::unsetConnectionResolver();
            Model::unsetEventDispatcher();
            foreach ([NotificationTemplateModel::class, IntegrationModel::class, FormFieldModel::class] as $class) {
                $class::clearBootedModels();
            }
        }
    }

    public function testNotificationTemplatesSplitGlobalAndFormSpecificAndKeepLegacyRowShape(): void
    {
        $global = NotificationTemplateModel::create($this->template('Global', 'global'));
        $second = NotificationTemplateModel::create($this->template('Second', 'second', ['autoText' => false, 'includeAttachments' => false, 'wrapperId' => 3]));
        $formSpecific = NotificationTemplateModel::create($this->template('Form', 'form', ['formId' => 12]));

        self::assertNotEmpty($global->uid, 'uid is generated on save');

        $repository = new NotificationTemplateRepository();

        $globals = $repository->globalRows();
        self::assertSame([$global->id, $second->id], array_keys($globals));
        self::assertSame(NotificationTemplateRepository::ROW_COLUMNS, array_keys($globals[$global->id]));
        self::assertTrue($globals[$global->id]['autoText']);
        self::assertTrue($globals[$global->id]['includeAttachments']);
        self::assertNull($globals[$global->id]['formId']);
        self::assertFalse($globals[$second->id]['autoText']);
        self::assertFalse($globals[$second->id]['includeAttachments']);
        self::assertSame(3, $globals[$second->id]['wrapperId']);
        self::assertSame($global->uid, $globals[$global->id]['uid']);

        $formRows = $repository->formSpecificRows();
        self::assertSame([$formSpecific->id], array_keys($formRows));
        self::assertSame(12, $formRows[$formSpecific->id]['formId']);

        self::assertSame($second->id, $repository->findRowById($second->id)['id']);
        self::assertNull($repository->findRowById(9999));
        self::assertSame($global->id, $repository->findRowByHandle('global')['id']);
        self::assertNull($repository->findRowByHandle('nope'));
    }

    public function testIntegrationRowsMatchTheLegacyQueryShape(): void
    {
        $a = IntegrationModel::create(['name' => 'OpenAI', 'handle' => 'openai', 'type' => 'ai', 'class' => 'A\OpenAI', 'metadata' => '{"k":"v"}']);
        IntegrationModel::create(['name' => 'Off', 'handle' => 'off', 'type' => 'crm', 'class' => 'B\Crm', 'enabled' => false]);
        IntegrationModel::create(['name' => 'Mon', 'handle' => 'mon', 'type' => 'single', 'class' => 'C\Mon']);

        $repository = new IntegrationRepository();

        $rows = $repository->allRows();
        self::assertSame(['openai', 'off', 'mon'], array_column($rows, 'handle'));
        self::assertSame(IntegrationRepository::ROW_COLUMNS, array_keys($rows[0]));
        self::assertSame($a->id, $rows[0]['id']);
        self::assertSame('{"k":"v"}', $rows[0]['metadata'], 'metadata stays a JSON string');
        self::assertTrue($rows[0]['enabled']);
        self::assertFalse($rows[0]['legacy']);
        self::assertFalse($rows[0]['connectionEstablished']);
        self::assertFalse($rows[1]['enabled']);
        self::assertSame($a->uid, $rows[0]['uid']);

        self::assertSame(['off'], array_column($repository->allRows('crm'), 'handle'));
        self::assertEqualsCanonicalizing(['A\OpenAI', 'B\Crm', 'C\Mon'], $repository->installedClasses());
        self::assertEqualsCanonicalizing(['ai', 'single'], $repository->enabledTypes());
        self::assertSame('mon', $repository->findRowByClass('C\Mon')['handle']);
        self::assertNull($repository->findRowByClass('Nope'));
        self::assertSame(1, $repository->countByClass('B\Crm'));
    }

    public function testFormFieldRowsJoinRowUidAndOrder(): void
    {
        DB::table(self::ROWS_TABLE)->insert([['id' => 1, 'uid' => 'row-1'], ['id' => 2, 'uid' => 'row-2']]);

        $b = FormFieldModel::create(['formId' => 1, 'type' => 'T', 'metadata' => '{"handle":"b"}', 'rowId' => 1, 'order' => 2]);
        $a = FormFieldModel::create(['formId' => 1, 'type' => 'T', 'metadata' => '{"handle":"a"}', 'rowId' => 1, 'order' => 1]);
        $other = FormFieldModel::create(['formId' => 2, 'type' => 'T', 'metadata' => '{"handle":"c"}', 'rowId' => 2, 'order' => 1]);
        // Orphaned field (row removed → rowId NULL): excluded by the inner join, as with the Yii query.
        FormFieldModel::create(['formId' => 1, 'type' => 'T', 'metadata' => '{"handle":"orphan"}', 'rowId' => null, 'order' => 3]);

        $repository = new FormFieldRepository();

        self::assertSame(4, $repository->count());

        $all = $repository->rows();
        self::assertCount(3, $all);
        self::assertSame(FormFieldRepository::ROW_COLUMNS, array_keys($all[0]));
        self::assertEqualsCanonicalizing([$a->id, $other->id, $b->id], array_column($all, 'id'));
        self::assertSame($b->id, end($all)['id'], 'order 2 sorts last');

        $form1 = $repository->rows(1);
        self::assertSame([$a->id, $b->id], array_column($form1, 'id'));
        self::assertSame(['row-1', 'row-1'], array_column($form1, 'rowUid'));
        self::assertSame(1, $form1[0]['formId']);
        self::assertSame(1, $form1[0]['rowId']);
        self::assertSame('{"handle":"a"}', $form1[0]['metadata']);
        self::assertSame($a->uid, $form1[0]['uid']);

        $found = $repository->findRowByUid($other->uid, 2);
        self::assertSame($other->id, $found['id']);
        self::assertSame('row-2', $found['rowUid']);
        self::assertNull($repository->findRowByUid($other->uid, 1), 'scoped to the form');
        self::assertNull($repository->findRowByUid('missing', 2));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function template(string $name, string $handle, array $overrides = []): array
    {
        return array_merge([
            'name' => $name,
            'handle' => $handle,
            'subject' => 'Subject',
            'fromName' => 'From',
            'fromEmail' => 'from@example.test',
            'bodyHtml' => '<p>Hi</p>',
        ], $overrides);
    }
}
