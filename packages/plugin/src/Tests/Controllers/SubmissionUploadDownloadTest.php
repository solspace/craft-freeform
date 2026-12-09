<?php

namespace Solspace\Freeform\Tests\Controllers;

use CraftCms\Cms\Asset\Assets;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Site\Sites;
use CraftCms\Cms\User\Elements\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\SubmissionsPageController;
use Solspace\Freeform\Library\Collections\FieldCollection;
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
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(SubmissionsPageController::class)]
class SubmissionUploadDownloadTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([true, true, true, false, true, NotFoundHttpException::class])]
    #[TestWith([false, true, true, true, true, AccessDeniedHttpException::class])]
    #[TestWith([true, false, true, true, true, AccessDeniedHttpException::class])]
    #[TestWith([true, true, false, true, true, AccessDeniedHttpException::class])]
    #[TestWith([true, true, true, true, false, AccessDeniedHttpException::class])]
    public function testInvalidDownloadsNeverOpenTheFile(bool $canAccess, bool $canViewSubmission, bool $canEditSite, bool $onSubmission, bool $canViewAsset, string $exception): void
    {
        [$controller, $asset] = $this->fixture($canAccess, $canViewSubmission, $canEditSite, $onSubmission, $canViewAsset);
        $asset->expects(self::never())->method('getStream');

        $this->expectException($exception);
        PermissionHelper::asAuthenticatedUser(
            static fn () => $controller->downloadUpload(25, 2, 10),
            $canAccess ? [strtolower(Freeform::PERMISSION_SUBMISSIONS_ACCESS)] : [],
        );
    }

    public function testAuthorizedDownloadStreamsTheFileWithoutCaching(): void
    {
        [$controller, $asset] = $this->fixture();
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, 'file');
        rewind($stream);
        $asset->expects(self::once())->method('getStream')->willReturn($stream);
        $asset->method('getFilename')->willReturn('upload.txt');
        $asset->method('getMimeType')->willReturn('text/plain');

        try {
            $response = PermissionHelper::asAuthenticatedUser(
                static fn () => $controller->downloadUpload(25, 2, 10),
                [strtolower(Freeform::PERMISSION_SUBMISSIONS_ACCESS)],
            );
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            self::assertStringContainsString('private', $response->headers->get('Cache-Control'));
            self::assertSame('text/plain', $response->headers->get('Content-Type'));
            self::assertSame('attachment; filename=upload.txt', $response->headers->get('Content-Disposition'));
            $this->expectOutputString('file');
            $response->sendContent();
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function fixture(bool $canAccess = true, bool $canViewSubmission = true, bool $canEditSite = true, bool $onSubmission = true, bool $canViewAsset = true): array
    {
        Cms::setIsInstalled();
        $field = $this->createStub(FileUploadField::class);
        $field->method('getId')->willReturn(2);
        $field->method('getValue')->willReturn($onSubmission ? ['10'] : ['11']);
        $submission = $this->createStub(Submission::class);
        $submission->siteId = 4;
        $submission->method('canView')->willReturn($canViewSubmission);
        $submission->method('getFieldCollection')->willReturn(new FieldCollection([$field]));
        $submissions = $this->createStub(SubmissionsService::class);
        $submissions->method('getSubmissionById')->willReturn($submission);

        $asset = $this->createMock(Asset::class);
        $asset->method('canView')->willReturn($canViewAsset);
        $assets = $this->createStub(Assets::class);
        $assets->method('getAssetById')->willReturn($asset);

        $sites = $this->createStub(Sites::class);
        $sites->method('getEditableSiteIds')->willReturn(collect($canEditSite ? [4] : [5]));
        app()->instance(Sites::class, $sites);
        app()->instance(Assets::class, $assets);
        $user = $this->createStub(User::class);
        $user->method('asElement')->willReturn($user);
        $user->method('can')->willReturn($canAccess);
        \CraftCms\Cms\craftAuth()->setUser($user);

        $controller = new SubmissionsPageController(
            $submissions,
            $this->createStub(SpamSubmissionsService::class),
            $this->createStub(FormsService::class),
            $this->createStub(StatusesService::class),
            $this->createStub(SubmissionUndoService::class),
            $this->createStub(ExportProfilesService::class),
            $this->createStub(IntegrationsService::class),
        );

        return [$controller, $asset];
    }
}
