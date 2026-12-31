<?php

namespace Solspace\Freeform\Tests\Models\Eloquent;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Models\Eloquent\FormModel;
use Solspace\Freeform\Models\Eloquent\FormRepository;

/**
 * Table / fillable / cast mapping only — no database. Needs Craft 6 (Eloquent + BaseModel), so it is skipped under
 * the plugin's own Craft 5 vendor. Run with:
 *   FREEFORM_TEST_AUTOLOAD=/path/to/dev/craft-6/vendor/autoload.php php vendor/bin/phpunit --filter FormModelTest.
 */
#[CoversClass(FormModel::class)]
class FormModelTest extends TestCase
{
    protected function setUp(): void
    {
        if (!FormRepository::isSupported()) {
            $this->markTestSkipped('Eloquent / CraftCms\Cms\Shared\BaseModel not available (Craft 5 vendor).');
        }
    }

    public function testMapsToTheFreeformFormsTableWithoutPrefix(): void
    {
        $model = new FormModel();

        self::assertSame('freeform_forms', $model->getTable());
        self::assertSame('freeform_forms', FormModel::TABLE);
        self::assertSame('id', $model->getKeyName());
        self::assertStringNotContainsString('{{', $model->getTable());
    }

    public function testFillableMatchesFormRecordColumns(): void
    {
        self::assertEqualsCanonicalizing(
            [
                'type',
                'name',
                'handle',
                'metadata',
                'returnUrlAllowedOrigins',
                'legacyReturnUrlSource',
                'allowAdvancedReturnUrlTwig',
                'allowAdvancedSaveRedirectTwig',
                'spamBlockCount',
                'order',
                'createdByUserId',
                'updatedByUserId',
                'dateArchived',
            ],
            (new FormModel())->getFillable(),
        );
    }

    public function testIdAndUidAreNotMassAssignable(): void
    {
        $model = new FormModel();
        $model->fill([
            'id' => 99,
            'uid' => 'forced',
            'name' => 'Contact',
            'handle' => 'contact',
            'unknown' => 'x',
        ]);

        self::assertSame('Contact', $model->name);
        self::assertSame('contact', $model->handle);
        self::assertNull($model->id);
        self::assertNull($model->uid);
        self::assertArrayNotHasKey('unknown', $model->getAttributes());
    }

    public function testSpamBlockCountDefaultsToZeroLikeFormRecordCreate(): void
    {
        self::assertSame(0, (new FormModel())->spamBlockCount);
    }

    public function testIntegerCasts(): void
    {
        $model = (new FormModel())->newFromBuilder([
            'id' => '7',
            'spamBlockCount' => '3',
            'order' => '2',
            'createdByUserId' => '1',
            'updatedByUserId' => null,
        ]);

        self::assertSame(7, $model->id);
        self::assertSame(3, $model->spamBlockCount);
        self::assertSame(2, $model->order);
        self::assertSame(1, $model->createdByUserId);
        self::assertNull($model->updatedByUserId);
    }

    public function testTimestampsUseCraftColumnNames(): void
    {
        $model = new FormModel();

        self::assertTrue($model->usesTimestamps());
        self::assertSame('dateCreated', $model->getCreatedAtColumn());
        self::assertSame('dateUpdated', $model->getUpdatedAtColumn());
    }

    public function testRowColumnsAreAllRealColumns(): void
    {
        $known = array_merge(
            (new FormModel())->getFillable(),
            ['id', 'uid', 'advancedPostForwardingIntegrationId', 'advancedPostForwardingUrlHash', 'dateCreated', 'dateUpdated'],
        );

        self::assertSame([], array_diff(FormRepository::ROW_COLUMNS, $known));
    }
}
