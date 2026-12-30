<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\db\Connection;
use craft\elements\Asset;
use craft\web\UploadedFile;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\controllers\FileUploadController;
use Solspace\Freeform\controllers\SubmitController;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\UnfinalizedFileRecord;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\SubmissionsService;
use yii\caching\ArrayCache;
use yii\mutex\Mutex;
use yii\web\NotFoundHttpException;
use yii\web\Request;
use yii\web\Response;

#[CoversNothing]
class SubmitFormHashTest extends TestCase
{
    private const SECURITY_KEY = 'form-hash-test';

    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    #[DataProvider('invalidHashes')]
    public function testRegularSubmitRejectsInvalidHash(array $body): void
    {
        $controller = $this->submitController($body);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Form not found');
        $controller->actionIndex();
    }

    public static function invalidHashes(): iterable
    {
        yield 'missing' => [[]];

        yield 'malformed' => [[SessionContext::KEY_HASH => 'invalid']];

        yield 'undecodable' => [[SessionContext::KEY_HASH => '0-page-session']];

        yield 'non-string' => [[SessionContext::KEY_HASH => []]];
    }

    public function testAjaxSubmitSendsExistingJsonErrorWith404(): void
    {
        $controller = $this->submitController([], ajax: true);
        $response = $this->createPartialMock(Response::class, ['send']);
        $controller->response = $response;

        // Stop after inspecting the response so the action's exit cannot end PHPUnit.
        $responseSent = new \RuntimeException('Response sent');
        $response->expects(self::once())->method('send')->willReturnCallback(static function () use ($response, $responseSent): void {
            self::assertSame(404, $response->getStatusCode());
            self::assertSame(Response::FORMAT_JSON, $response->format);
            self::assertFalse($response->data['success']);
            self::assertSame('Form not found', $response->data['message']);

            throw $responseSent;
        });

        $this->expectExceptionObject($responseSent);
        $controller->actionIndex();
    }

    public function testQuickSaveRejectsMissingHash(): void
    {
        $controller = $this->submitController(['storage-secret' => 'test-secret']);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Form not found');
        $controller->actionQuickSave();
    }

    public function testFileUploadRejectsMissingHash(): void
    {
        $controller = $this->createPartialMock(FileUploadController::class, ['getFormsService']);
        $controller->request = $this->setRequest([]);
        $controller->expects(self::never())->method('getFormsService');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Form not found');
        $controller->actionPost();
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testClassicUploadChecksTheExistingFileLimitUnderItsTokenLock(bool $lockAvailable): void
    {
        $controller = $this->createPartialMock(FileUploadController::class, ['getFormsService', 'getFilesService', 'asJson']);
        $this->setRequest([]);
        $controller->request = $this->setRequest([
            SessionContext::KEY_HASH => HashHelper::hash(42, self::SECURITY_KEY).'-page-session',
            'handle' => 'attachment',
        ]);
        $db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $db->createCommand()->createTable(UnfinalizedFileRecord::TABLE, [
            'id' => 'pk',
            'fieldHandle' => 'string',
            'formToken' => 'string',
        ])->execute();
        $db->createCommand()->insert(UnfinalizedFileRecord::TABLE, [
            'fieldHandle' => 'attachment', 'formToken' => 'test-form-token',
        ])->execute();
        $mutex = $this->createMock(Mutex::class);
        $mutex->expects(self::once())->method('acquire')
            ->with('freeform-classic-file-token-'.hash('sha256', 'test-form-token'), 5)
            ->willReturn($lockAvailable)
        ;
        $mutex->expects($lockAvailable ? self::once() : self::never())->method('release');
        \Craft::$app->db = $db;
        \Craft::$app->mutex = $mutex;

        $form = $this->createMock(Form::class);
        $properties = new PropertyBag($form);
        $properties->set(FormSecret::KEY, 'test-form-token');
        $field = $this->createStub(FileDragAndDropField::class);
        $field->method('getFileCount')->willReturn(1);
        $form->method('getProperties')->willReturn($properties);
        $form->method('get')->with('attachment')->willReturn($field);
        $form->method('isFormPosted')->willReturn(true);
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormById')->with(42)->willReturn($form);
        $controller->method('getFormsService')->willReturn($forms);
        $controller->expects(self::never())->method('getFilesService');
        $controller->method('asJson')->willReturn(new Response(['charset' => 'UTF-8']));

        $previousYiiApp = \Yii::$app;
        \Yii::$app = \Craft::$app;

        try {
            self::assertSame($lockAvailable ? 400 : 429, $controller->actionPost()->getStatusCode());
        } finally {
            \Yii::$app = $previousYiiApp;
            $db->close();
        }
    }

    #[TestWith([1, 100, 800])]
    #[TestWith([100, 1, 600 * 1024])]
    public function testClassicUploadBudgetSurvivesRenderingAnotherFormToken(int $fileLimit, int $sizeLimit, int $fileSize): void
    {
        $this->setRequest([]);
        $request = $this->setRequest([
            SessionContext::KEY_HASH => HashHelper::hash(42, self::SECURITY_KEY).'-page-session',
            'handle' => 'attachment',
        ]);
        $request->method('getUserIP')->willReturn('192.0.2.55');
        $db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $db->createCommand()->createTable(UnfinalizedFileRecord::TABLE, [
            'id' => 'pk', 'fieldHandle' => 'string', 'formToken' => 'string',
        ])->execute();
        $mutex = $this->createStub(Mutex::class);
        $mutex->method('acquire')->willReturn(true);
        \Craft::$app->db = $db;
        \Craft::$app->mutex = $mutex;
        \Craft::$app->cache = new ArrayCache();

        $form = $this->createMock(Form::class);
        $properties = new PropertyBag($form);
        $properties->set(FormSecret::KEY, 'initial-test-token');
        $field = $this->createStub(FileDragAndDropField::class);
        $field->method('getHandle')->willReturn('attachment');
        $field->method('getFileCount')->willReturn(1);
        $field->method('isValid')->willReturn(true);
        $form->method('getProperties')->willReturn($properties);
        $form->method('get')->with('attachment')->willReturn($field);
        $form->method('isFormPosted')->willReturn(true);
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormById')->with(42)->willReturn($form);
        $settings = $this->createStub(SettingsService::class);
        $settingsModel = $this->createStub(Settings::class);
        $settingsModel->classicUploadMaxFiles = $fileLimit;
        $settingsModel->classicUploadMaxMiB = $sizeLimit;
        $settings->method('getSettingsModel')->willReturn($settingsModel);

        $files = $this->createMock(FilesService::class);
        $asset = $this->createStub(Asset::class);
        $files->expects(self::once())->method('uploadDragAndDropFile')->with($field, $form)->willReturn($asset);
        $controller = $this->createPartialMock(FileUploadController::class, ['getFormsService', 'getFilesService', 'getSettingsService', 'asJson']);
        $controller->request = $request;
        $controller->method('getFormsService')->willReturn($forms);
        $controller->method('getFilesService')->willReturn($files);
        $controller->method('getSettingsService')->willReturn($settings);
        $controller->method('asJson')->willReturnCallback(static fn () => new Response(['charset' => 'UTF-8']));

        $originalFiles = $_FILES;
        $originalYiiApp = \Yii::$app;
        \Yii::$app = \Craft::$app;
        $_FILES = [
            'attachment' => [
                'name' => 'attachment.txt',
                'type' => 'text/plain',
                'tmp_name' => 'qa-upload-file',
                'error' => \UPLOAD_ERR_OK,
                'size' => $fileSize,
            ],
        ];
        UploadedFile::reset();

        try {
            self::assertSame(200, $controller->actionPost()->getStatusCode());

            $properties->set(FormSecret::KEY, 'another-valid-test-token');
            $response = $controller->actionPost();
            self::assertSame(429, $response->getStatusCode());
            self::assertGreaterThan(0, (int) $response->getHeaders()->get('Retry-After'));
        } finally {
            $_FILES = $originalFiles;
            UploadedFile::reset();
            \Yii::$app = $originalYiiApp;
            $db->close();
        }
    }

    public function testValidHashResolvesFormForThePostedSiteAndInstance(): void
    {
        $formHash = HashHelper::hash(42, self::SECURITY_KEY);
        $controller = $this->submitController([
            SessionContext::KEY_HASH => $formHash.'-page-session',
            SessionContext::KEY_SITE_HANDLE => 'secondary',
            SessionContext::KEY_UNIQUE_ID => 'form-instance',
        ]);
        $form = $this->createMock(Form::class);
        $form->expects(self::once())->method('handleRequest')->with($controller->request)->willReturn(false);
        $form->expects(self::once())->method('persistState');

        $forms = $this->createMock(FormsService::class);
        $forms->expects(self::once())->method('getFormById')->with(42, 'secondary', 'form-instance')->willReturn($form);
        $controller->method('getFormsService')->willReturn($forms);
        $controller->method('getSubmissionsService')->willReturn($this->createStub(SubmissionsService::class));

        self::assertNull($controller->actionIndex());
    }

    private function submitController(array $body, bool $ajax = false): MockObject&SubmitController
    {
        $controller = $this->createPartialMock(SubmitController::class, ['getFormsService', 'getSubmissionsService']);
        $controller->request = $this->setRequest($body, $ajax);

        return $controller;
    }

    private function setRequest(array $body, bool $ajax = false): Request
    {
        $request = $this->createStub(Request::class);
        $request->method('getIsPost')->willReturn(true);
        $request->method('getIsAjax')->willReturn($ajax);
        $request->method('getIsConsoleRequest')->willReturn(false);
        $request->method('post')->willReturnCallback(static fn ($name, $default = null) => $body[$name] ?? $default);
        \Craft::$app = new class($request, self::SECURITY_KEY) {
            public Connection $db;
            public Mutex $mutex;
            public ArrayCache $cache;

            public function __construct(public Request $request, private string $securityKey) {}

            public function getRequest(): Request
            {
                return $this->request;
            }

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getMutex(): Mutex
            {
                return $this->mutex;
            }

            public function getCache(): ArrayCache
            {
                return $this->cache;
            }

            public function getUser(): self
            {
                return $this;
            }

            public function getId(): ?int
            {
                return null;
            }

            public function getConfig(): object
            {
                return $this;
            }

            public function getGeneral(): object
            {
                return (object) ['securityKey' => $this->securityKey];
            }
        };

        return $request;
    }
}
