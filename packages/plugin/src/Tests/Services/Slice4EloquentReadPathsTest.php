<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserSettingsProvider;
use Solspace\Freeform\Http\Controllers\Api\Templates\PdfTemplatesController;
use Solspace\Freeform\Models\Eloquent\ExportNotificationRepository;
use Solspace\Freeform\Models\Eloquent\ExportProfileRepository;
use Solspace\Freeform\Models\Eloquent\LimitedUsersRepository;
use Solspace\Freeform\Models\Eloquent\PdfTemplateRepository;
use Solspace\Freeform\Models\Eloquent\RowNormalizer;
use Solspace\Freeform\Models\Eloquent\SavedFormRepository;
use Solspace\Freeform\Models\Eloquent\SubmissionNoteRepository;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Services\Pro\ExportNotificationsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;

/**
 * Services / providers read from Eloquent repositories when one is set
 * (the seam), and never touch the Yii query/record for those reads.
 */
#[CoversClass(ExportProfilesService::class)]
#[CoversClass(ExportNotificationsService::class)]
#[CoversClass(LimitedUserSettingsProvider::class)]
#[CoversClass(PdfTemplateRepository::class)]
#[CoversClass(RowNormalizer::class)]
class Slice4EloquentReadPathsTest extends TestCase
{
    protected function tearDown(): void
    {
        PdfTemplateRepository::gate()->set(null);
        LimitedUsersRepository::gate()->set(null);
        SubmissionNoteRepository::gate()->set(null);
        SavedFormRepository::gate()->set(null);
        ExportProfileRepository::gate()->set(null);
        ExportNotificationRepository::gate()->set(null);

        $ref = new \ReflectionProperty(ExportProfilesService::class, 'profileCache');
        $ref->setValue(null, null);
        $ref = new \ReflectionProperty(ExportProfilesService::class, 'allProfilesLoaded');
        $ref->setValue(null, null);
    }

    public function testExportProfilesServiceReadsAllFromEloquent(): void
    {
        $repository = $this->createMock(ExportProfileRepository::class);
        $repository->expects(self::once())->method('allRows')->willReturn([
            [
                'id' => 1,
                'formId' => 9,
                'name' => 'Weekly',
                'limit' => null,
                'dateRange' => null,
                'rangeStart' => null,
                'rangeEnd' => null,
                'fields' => '[]',
                'filters' => null,
                'statuses' => '*',
                'allowedExportTypes' => null,
                'formatting' => null,
            ],
        ]);

        $service = new ExportProfilesService();
        $service->setEloquentRepository($repository);

        $profiles = $service->getAllProfiles();
        self::assertSame([1], array_keys($profiles));
        self::assertInstanceOf(ExportProfileModel::class, $profiles[1]);
        self::assertSame('Weekly', $profiles[1]->name);
        self::assertSame([1], array_keys($service->getAllProfiles()), 'second call is cached');
    }

    public function testExportProfilesServiceLooksUpByIdViaEloquent(): void
    {
        $repository = $this->createMock(ExportProfileRepository::class);
        $repository->expects(self::once())->method('findRowById')->with(4)->willReturn([
            'id' => 4,
            'formId' => 1,
            'name' => 'Solo',
            'limit' => 10,
            'dateRange' => null,
            'rangeStart' => null,
            'rangeEnd' => null,
            'fields' => '[]',
            'filters' => null,
            'statuses' => '*',
            'allowedExportTypes' => null,
            'formatting' => null,
        ]);

        $service = new ExportProfilesService();
        $service->setEloquentRepository($repository);

        self::assertSame('Solo', $service->getProfileById(4)?->name);
        self::assertSame('Solo', $service->getProfileById(4)?->name, 'cached');
    }

    public function testExportNotificationsServiceReadsFromEloquent(): void
    {
        $repository = $this->createMock(ExportNotificationRepository::class);
        $repository->expects(self::once())->method('allRows')->willReturn([]);
        $repository->expects(self::once())->method('findRowById')->with(3)->willReturn(null);
        $repository->expects(self::once())->method('namesById')->willReturn([2 => 'Digest']);

        $service = new ExportNotificationsService();
        $service->setEloquentRepository($repository);

        self::assertSame([], $service->getAll());
        self::assertNull($service->getById(3));
        self::assertSame([2 => 'Digest'], $service->getAllNamesById());
    }

    public function testLimitedUserSettingsProviderReadsSettingsJsonFromEloquent(): void
    {
        $repository = $this->createMock(LimitedUsersRepository::class);
        $repository->expects(self::once())->method('findRowById')->with(7)->willReturn([
            'id' => 7,
            'name' => 'Editors',
            'description' => '',
            'settings' => '{"props.date":["datepicker","nativeTypes"]}',
            'dateCreated' => null,
            'dateUpdated' => null,
            'uid' => 'u',
        ]);

        $provider = new LimitedUserSettingsProvider();
        $provider->setEloquentRepository($repository);

        $settings = $provider->getSettings(7);
        self::assertIsArray($settings);
        self::assertContains('picker', $settings['props.date']);
        self::assertSame($settings, $provider->getSettings(7), 'cached');
    }

    public function testPdfTemplateRepositoryToRowNormalizesInts(): void
    {
        $row = PdfTemplateRepository::toRow([
            'id' => '3',
            'name' => 'Invoice',
            'description' => null,
            'fileName' => 'invoice.pdf',
            'body' => '<p>x</p>',
            'sortOrder' => '2',
            'dateCreated' => null,
            'dateUpdated' => null,
            'uid' => 'abc',
            'extra' => 'dropped',
        ]);

        self::assertSame(3, $row['id']);
        self::assertSame(2, $row['sortOrder']);
        self::assertSame('Invoice', $row['name']);
        self::assertArrayNotHasKey('extra', $row);
    }

    public function testPdfTemplatesControllerToPayloadMapsRecords(): void
    {
        $record = new class {
            public mixed $id = 1;
            public mixed $name = 'A';
            public mixed $description = 'B';
        };

        self::assertSame(
            [['id' => 1, 'name' => 'A', 'description' => 'B']],
            PdfTemplatesController::toPayload([$record]),
        );
    }

    public function testSubmissionNoteAndSavedFormRowNormalizers(): void
    {
        $note = SubmissionNoteRepository::toRow([
            'id' => '1',
            'submissionId' => '9',
            'note' => 'hello',
            'dateCreated' => null,
            'dateUpdated' => null,
            'uid' => 'n',
        ]);
        self::assertSame(1, $note['id']);
        self::assertSame(9, $note['submissionId']);

        $saved = SavedFormRepository::toRow([
            'id' => '2',
            'sessionId' => 's',
            'formId' => '5',
            'token' => 't',
            'payload' => 'p',
            'dateCreated' => null,
            'dateUpdated' => null,
            'uid' => 'u',
        ]);
        self::assertSame(2, $saved['id']);
        self::assertSame(5, $saved['formId']);
    }
}
