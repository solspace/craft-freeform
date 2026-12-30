<?php

namespace Solspace\Freeform\Tests\Services;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Actions\ExportCSVAction;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\QuickExportPageController;
use Solspace\Freeform\Http\Controllers\Cp\SubmissionsPageController;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use Solspace\Freeform\Services\SpamSubmissionsService;
use Solspace\Freeform\Services\StatusesService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Services\SubmissionUndoService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(ExportProfilesService::class)]
#[CoversClass(ExportCSVAction::class)]
#[CoversClass(QuickExportPageController::class)]
#[CoversClass(SubmissionsPageController::class)]
class SubmissionExportSelectionTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['dialogue'])]
    #[TestWith(['quickExport'])]
    #[TestWith(['export'])]
    #[TestWith(['validateExport'])]
    #[TestWith(['elementAction'])]
    public function testQuickExportRequiresItsOwnPermission(string $entryPoint): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::never())->method('getAllForms');
        $service = $this->createMock(ExportProfilesService::class);
        $service->expects(self::never())->method('getSubmissionForExport');
        $controller = new QuickExportPageController($forms, $service);
        $request = Request::create('/');

        $this->expectException(AccessDeniedHttpException::class);

        PermissionHelper::asAuthenticatedUser(fn () => match ($entryPoint) {
            'dialogue' => $controller->dialogue($request),
            'quickExport' => $controller->export($request),
            'export' => $this->pageController($service)->export($request),
            'validateExport' => $this->pageController($service)->validateExport($request),
            'elementAction' => (new ExportCSVAction())->performAction($this->queryWithFormIds(['12'])),
        }, [Freeform::PERMISSION_SUBMISSIONS_ACCESS, Freeform::PERMISSION_SUBMISSIONS_READ]);
    }

    public function testMixedFormSelectionIsRejectedBeforeContentCanDropSubmissions(): void
    {
        $query = $this->queryWithFormIds(['12', '34', '12']);
        $query->expects(self::never())->method('one');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Submissions from multiple forms cannot be exported together. Please select submissions from a single form and try again.');

        (new ExportProfilesService())->getSubmissionForExport($query);
    }

    public function testSingleFormSelectionLoadsContentWithoutChangingTheSelectedIds(): void
    {
        $query = $this->queryWithFormIds(['12', '12']);
        $query->id([101, 102]);
        $submission = $this->createMock(Submission::class);
        $columns = $query->getQuery()->columns;
        $query->expects(self::once())->method('one')->willReturnCallback(static function () use ($query, $submission, $columns) {
            self::assertFalse($query->skipContent);
            self::assertSame([101, 102], $query->id);
            self::assertSame($columns, $query->getQuery()->columns);

            return $submission;
        });

        self::assertSame($submission, (new ExportProfilesService())->getSubmissionForExport($query));
    }

    public function testEmptySelectionDoesNotLoadOrExportContent(): void
    {
        $query = $this->queryWithFormIds([]);
        $query->expects(self::never())->method('one');

        $this->expectException(FreeformException::class);
        $this->expectExceptionMessage('No submissions found');

        (new ExportProfilesService())->getSubmissionForExport($query);
    }

    public function testSubmissionRemovedAfterValidationIsHandled(): void
    {
        $query = $this->queryWithFormIds(['12']);
        $query->expects(self::once())->method('one')->willReturn(null);

        $this->expectException(FreeformException::class);
        $this->expectExceptionMessage('No submissions found');

        (new ExportProfilesService())->getSubmissionForExport($query);
    }

    public function testElementActionReportsMixedFormValidationWithoutExporting(): void
    {
        $service = $this->getMockBuilder(ExportProfilesService::class)->onlyMethods(['getExportSettings', 'outputFile'])->getMock();
        $service->expects(self::never())->method('getExportSettings');
        $service->expects(self::never())->method('outputFile');
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        app()->instance(Freeform::class, $plugin);
        $plugin->method('__get')->with('exportProfiles')->willReturn($service);

        $query = $this->queryWithFormIds(['12', '34']);
        $query->expects(self::never())->method('one');
        $action = new ExportCSVAction();

        self::assertFalse($action->performAction($query));
        self::assertSame('Submissions from multiple forms cannot be exported together. Please select submissions from a single form and try again.', $action->getMessage());
    }

    public function testControllerValidatesAllPostedIdsBeforeExporting(): void
    {
        $service = $this->createMock(ExportProfilesService::class);
        $service->expects(self::never())->method('export');
        $service->expects(self::once())->method('getSubmissionForExport')->willReturnCallback(static function (SubmissionQuery $query) {
            self::assertSame(['101', '102'], $query->id);
            self::assertNull($query->formId);

            throw new BadRequestHttpException('Mixed-form export rejected');
        });

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Mixed-form export rejected');

        $this->pageController($service)->export(
            Request::create('/freeform/submissions/export', 'POST', ['submissionIds' => '101,102'])
        );
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testValidationEndpointReturnsInlineErrorsWithoutStartingAnExport(bool $mixedForms): void
    {
        $message = $mixedForms ? 'Select submissions from a single form.' : 'No submissions found';
        $service = $this->createMock(ExportProfilesService::class);
        $service->expects(self::never())->method('export');
        $service->expects(self::once())->method('getSubmissionForExport')->willThrowException(
            $mixedForms ? new BadRequestHttpException($message) : new FreeformException($message)
        );

        $response = $this->pageController($service)->validateExport(
            Request::create('/freeform/submissions/validate-export', 'POST', ['submissionIds' => '101,102'])
        );

        self::assertSame(['success' => false, 'message' => $message], $response->getData(true));
    }

    private function pageController(ExportProfilesService $exportProfiles): SubmissionsPageController
    {
        return new SubmissionsPageController(
            $this->createMock(SubmissionsService::class),
            $this->createMock(SpamSubmissionsService::class),
            $this->createMock(FormsService::class),
            $this->createMock(StatusesService::class),
            $this->createMock(SubmissionUndoService::class),
            $exportProfiles,
            $this->createMock(IntegrationsService::class),
        );
    }

    private function queryWithFormIds(array $formIds): SubmissionQuery
    {
        $query = $this->getMockBuilder(SubmissionExportSelectionQuery::class)
            ->setConstructorArgs([Submission::class])
            ->onlyMethods(['one'])
            ->getMock()
        ;
        $query->selectedFormIds = $formIds;

        return $query;
    }
}

class SubmissionExportSelectionQuery extends SubmissionQuery
{
    public array $selectedFormIds = [];

    public function column($db = null): array
    {
        // Reproduce the query's single-form inference when content is loaded.
        return $this->skipContent ? $this->selectedFormIds : \array_slice($this->selectedFormIds, 0, 1);
    }
}
