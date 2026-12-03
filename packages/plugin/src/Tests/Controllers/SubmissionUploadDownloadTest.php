<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\elements\Asset;
use craft\elements\User;
use craft\services\Assets;
use craft\services\Sites;
use craft\web\Request;
use craft\web\User as UserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\controllers\SubmissionsController;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Services\SubmissionsService;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

#[CoversClass(SubmissionsController::class)]
class SubmissionUploadDownloadTest extends TestCase
{
    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    #[TestWith([true, true, true, false, true, NotFoundHttpException::class])]
    #[TestWith([false, true, true, true, true, ForbiddenHttpException::class])]
    #[TestWith([true, false, true, true, true, ForbiddenHttpException::class])]
    #[TestWith([true, true, false, true, true, ForbiddenHttpException::class])]
    #[TestWith([true, true, true, true, false, ForbiddenHttpException::class])]
    public function testInvalidDownloadsNeverOpenTheFile(bool $canAccess, bool $canViewSubmission, bool $canEditSite, bool $onSubmission, bool $canViewAsset, string $exception): void
    {
        [$controller, $asset] = $this->fixture($canAccess, $canViewSubmission, $canEditSite, $onSubmission, $canViewAsset);
        $asset->expects(self::never())->method('getStream');

        $this->expectException($exception);
        $controller->actionDownloadUpload(25, 2, 10);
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
        $asset->size = 4;

        try {
            $controller->response->expects(self::once())->method('sendStreamAsFile')
                ->with($stream, 'upload.txt', ['fileSize' => 4, 'mimeType' => 'text/plain'])
                ->willReturnSelf()
            ;
            $response = $controller->actionDownloadUpload(25, 2, 10);
            self::assertSame('private, no-store', $response->getHeaders()->get('Cache-Control'));
        } finally {
            fclose($stream);
        }
    }

    private function fixture(bool $canAccess = true, bool $canViewSubmission = true, bool $canEditSite = true, bool $onSubmission = true, bool $canViewAsset = true): array
    {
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

        $request = $this->createStub(Request::class);
        $request->method('getIsCpRequest')->willReturn(true);
        $sites = $this->createStub(Sites::class);
        $sites->method('getEditableSiteIds')->willReturn($canEditSite ? [4] : [5]);
        $user = $this->createStub(UserSession::class);
        $user->method('getIsGuest')->willReturn(false);
        $user->method('getIdentity')->willReturn($this->createStub(User::class));
        $user->method('checkPermission')->willReturn($canAccess);
        \Craft::$app = new class($request, $user, $sites, $assets) {
            public function __construct(public Request $request, private UserSession $user, private Sites $sites, private Assets $assets) {}

            public function getUser(): UserSession
            {
                return $this->user;
            }

            public function getSites(): Sites
            {
                return $this->sites;
            }

            public function getAssets(): Assets
            {
                return $this->assets;
            }
        };
        $controller = $this->getMockBuilder(SubmissionsController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSubmissionsService'])
            ->getMock()
        ;
        $controller->request = $request;
        $controller->response = $this->createPartialMock(Response::class, ['sendStreamAsFile']);
        $controller->method('getSubmissionsService')->willReturn($submissions);

        return [$controller, $asset];
    }
}
