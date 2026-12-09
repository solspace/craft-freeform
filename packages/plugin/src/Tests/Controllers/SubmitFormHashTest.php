<?php

namespace Solspace\Freeform\Tests\Controllers;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Files\FileUploadController;
use Solspace\Freeform\Http\Controllers\Submit\SubmitController;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(SubmitController::class)]
#[CoversClass(FileUploadController::class)]
class SubmitFormHashTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        (new \ReflectionProperty(app(), 'isRunningInConsole'))->setValue(app(), false);
        $plugin = $this->createConfiguredStub(Freeform::class, [
            'edition' => new EditionHelper(Freeform::EDITION_LITE, Freeform::editions()),
        ]);
        app()->instance(Freeform::class, $plugin);
    }

    #[DataProvider('invalidHashes')]
    public function testSubmitRejectsInvalidHash(array $body, bool $ajax = false): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::never())->method('getFormById');
        $response = ($this->controller($forms))($this->request($body, $ajax));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(['success' => false, 'message' => 'Form with ID null not found'], $response->getData(true));
    }

    public static function invalidHashes(): iterable
    {
        yield 'missing' => [[]];

        yield 'malformed' => [[SessionContext::KEY_HASH => 'invalid']];

        yield 'undecodable' => [[SessionContext::KEY_HASH => '0-page-session']];

        yield 'non-string' => [[SessionContext::KEY_HASH => []]];

        yield 'missing over AJAX' => [[], true];
    }

    public function testQuickSaveRejectsMissingHash(): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::never())->method('getFormById');
        $response = $this->controller($forms)->quickSave($this->request(['storage-secret' => 'test-secret']));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Form with ID null not found', $response->getData(true)['message']);
    }

    public function testFileUploadRejectsMissingHash(): void
    {
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::never())->method('getFormById');
        $controller = new FileUploadController($forms, $this->createStub(FilesService::class), $this->createStub(SubmissionsService::class));

        $this->expectException(NotFoundHttpException::class);
        $controller->upload($this->request([]));
    }

    public function testValidHashResolvesFormForThePostedSiteAndInstance(): void
    {
        $formHash = HashHelper::hash(42, SecurityHelper::getSecurityKey());
        $request = $this->request([
            SessionContext::KEY_HASH => $formHash.'-page-session',
            SessionContext::KEY_SITE_HANDLE => 'secondary',
            SessionContext::KEY_UNIQUE_ID => 'form-instance',
        ]);
        $form = $this->createMock(Form::class);
        $form->expects(self::once())->method('handleRequest')->with($request)->willReturn(false);
        $form->expects(self::once())->method('persistState');
        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::once())->method('getFormById')->with(42, 'secondary', 'form-instance')->willReturn($form);

        self::assertSame(303, ($this->controller($forms))($request)->getStatusCode());
    }

    private function controller(FormsService $forms): SubmitController
    {
        return new SubmitController($forms, $this->createStub(SubmissionsService::class), app(FreeformDispatcher::class));
    }

    private function request(array $body, bool $ajax = false): Request
    {
        $headers = $ajax ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : [];
        $request = Request::create('/freeform/submit', 'POST', $body, server: $headers);
        app()->instance('request', $request);

        return $request;
    }
}
