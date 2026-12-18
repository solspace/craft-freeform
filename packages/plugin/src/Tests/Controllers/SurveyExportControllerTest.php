<?php

namespace Solspace\Freeform\Tests\Controllers;

use craft\config\GeneralConfig;
use craft\elements\User as UserElement;
use craft\events\RegisterUrlRulesEvent;
use craft\services\Config;
use craft\services\Path;
use craft\web\Request;
use craft\web\UrlManager as CraftUrlManager;
use craft\web\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Controllers\ExportController;
use Solspace\Freeform\Bundles\Form\Types\Surveys\EventListeners\RegisterControllers;
use Solspace\Freeform\Bundles\Form\Types\Surveys\SurveysBundle;
use yii\base\Action;
use yii\base\Event;
use yii\base\Module;
use yii\helpers\FileHelper;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\HeaderCollection;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;
use yii\web\UrlManager;
use yii\web\UrlRule;

#[CoversClass(ExportController::class)]
class SurveyExportControllerTest extends TestCase
{
    private const PERMISSIONS = ['accessCp', 'accessPlugin-freeform', SurveysBundle::PERMISSION_SURVEYS_ACCESS];

    private mixed $previousCraftApp;
    private mixed $previousYiiApp;
    private string $tempPath;

    protected function setUp(): void
    {
        $this->previousCraftApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->tempPath = sys_get_temp_dir().'/freeform-survey-test-'.bin2hex(random_bytes(16));
        FileHelper::createDirectory($this->tempPath, 0700);
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousCraftApp;
        \Yii::$app = $this->previousYiiApp;
        FileHelper::removeDirectory($this->tempPath);
    }

    #[TestWith(['pdf', ['accessCp']])]
    #[TestWith(['images', ['accessCp']])]
    #[TestWith(['pdf', ['accessCp', 'accessPlugin-freeform']])]
    #[TestWith(['images', ['accessCp', 'accessPlugin-freeform']])]
    #[TestWith(['pdf', ['accessCp', SurveysBundle::PERMISSION_SURVEYS_ACCESS]])]
    #[TestWith(['images', ['accessCp', SurveysBundle::PERMISSION_SURVEYS_ACCESS]])]
    public function testExportRequiresBothFreeformPermissions(string $action, array $permissions): void
    {
        $controller = $this->controller([], $permissions);

        $this->expectException(ForbiddenHttpException::class);
        $controller->runAction($action);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testControlPanelOnlyUserReceives403ThroughEitherExportUrl(): void
    {
        $bundle = new class extends RegisterControllers {
            public array $controllers = [];

            protected function registerController(string $key, string $class): void
            {
                $this->controllers[$key] = $class;
            }
        };
        $event = new RegisterUrlRulesEvent(['rules' => []]);
        $generalConfig = new GeneralConfig();
        $this->controller([], ['accessCp']);
        \Craft::$app->config = $this->createConfiguredMock(Config::class, ['getGeneral' => $generalConfig]);
        Event::trigger(CraftUrlManager::class, CraftUrlManager::EVENT_REGISTER_CP_URL_RULES, $event);
        $urlManager = new UrlManager([
            'enablePrettyUrl' => true,
            'cache' => null,

            'enableStrictParsing' => true,
            'rules' => array_filter($event->rules, static fn ($rule) => $rule instanceof UrlRule),
        ]);

        // Craft has already stripped the control panel trigger when it reads the request path.
        foreach (['pdf', 'images'] as $action) {
            foreach (["freeform/export/surveys/{$action}", "actions/freeform/surveys-export/{$action}"] as $path) {
                $route = $this->resolveExportRoute($path, $urlManager, $generalConfig);
                self::assertSame("freeform/surveys-export/{$action}", $route, "/admin/{$path}");

                $controller = $this->controller([], ['accessCp']);
                self::assertSame($bundle->controllers['surveys-export'], $controller::class);
                $controller->request->expects(self::never())->method('getBodyParam');

                $controller->module->controllerMap['surveys-export'] = static fn () => $controller;

                try {
                    $controller->module->runAction(substr($route, \strlen('freeform/')));
                    self::fail("Expected HTTP 403 for /admin/{$path}.");
                } catch (ForbiddenHttpException $exception) {
                    self::assertSame(403, $exception->statusCode, "/admin/{$path}");
                }
            }
        }
    }

    public function testExportRequiresControlPanelRequest(): void
    {
        $controller = $this->controller([], isCp: false);

        $this->expectException(BadRequestHttpException::class);
        $controller->runAction('images');
    }

    public function testExportRequiresPost(): void
    {
        $controller = $this->controller([], method: 'GET');

        $this->expectException(MethodNotAllowedHttpException::class);
        $controller->runAction('pdf');
    }

    public function testAuthorizedUserCanDownloadMultipagePdf(): void
    {
        $png = $this->image('png');
        $controller = $this->controller(['image' => 'data:image/png;base64,'.base64_encode($png)]);

        $response = $controller->runAction('pdf');

        self::assertSame(200, $response->statusCode);
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringContainsString('attachment; filename="survey-', $response->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF-', $response->content);
        self::assertGreaterThan(1, preg_match_all('/\/Type\s*\/Page\b/', $response->content));
        self::assertSame([], glob($this->tempPath.'/*'));
    }

    public function testAuthorizedUserCanDownloadImageArchive(): void
    {
        $jpeg = $this->image('jpeg');
        $dataUrl = 'data:image/jpeg;base64,'.base64_encode($jpeg);
        $controller = $this->controller(['imageData' => [$dataUrl, $dataUrl]]);

        $response = $controller->runAction('images');

        self::assertSame(200, $response->statusCode);
        self::assertSame('application/zip', $response->headers->get('Content-Type'));
        self::assertStringContainsString('attachment; filename="download.zip"', $response->headers->get('Content-Disposition'));
        self::assertSame([], glob($this->tempPath.'/*'));

        $path = $this->tempPath.'/download.zip';
        file_put_contents($path, $response->content);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));

        try {
            self::assertSame(2, $zip->numFiles);
            self::assertSame($jpeg, $zip->getFromName('1_field.jpg'));
            self::assertSame($jpeg, $zip->getFromName('2_field.jpg'));
        } finally {
            $zip->close();
        }
    }

    public function testImageArchiveRejectsTooManyEntries(): void
    {
        $dataUrl = 'data:image/jpeg;base64,'.base64_encode($this->image('jpeg'));
        $controller = $this->controller(['imageData' => array_fill(0, 251, $dataUrl)]);

        $this->expectExceptionMessage('Invalid number of survey images.');
        $this->expectException(BadRequestHttpException::class);
        $controller->runAction('images');
    }

    public function testImageArchiveRejectsOversizedAggregatePayload(): void
    {
        $dataUrl = 'data:image/jpeg;base64,'.base64_encode($this->image('jpeg'));
        // Base64 permits whitespace, so every entry still decodes to the same valid JPEG.
        $entry = str_pad($dataUrl, 128 * 1024);
        $controller = $this->controller(['imageData' => array_fill(0, 129, $entry)]);

        $this->expectExceptionMessage('Invalid survey image or export is too large.');
        $this->expectException(BadRequestHttpException::class);

        try {
            $controller->runAction('images');
        } finally {
            self::assertSame([], glob($this->tempPath.'/*'));
        }
    }

    public function testPdfRejectsOversizedInput(): void
    {
        $dataUrl = 'data:image/png;base64,'.str_repeat('A', 16 * 1024 * 1024);
        $controller = $this->controller(['image' => $dataUrl]);

        $this->expectExceptionMessage('Invalid survey image or export is too large.');
        $this->expectException(BadRequestHttpException::class);
        $controller->runAction('pdf');
    }

    public function testInvalidImageCleansUpPartiallyBuiltArchive(): void
    {
        $dataUrl = 'data:image/jpeg;base64,'.base64_encode($this->image('jpeg'));
        $controller = $this->controller(['imageData' => [$dataUrl, 'invalid image']]);

        try {
            $this->expectException(BadRequestHttpException::class);
            $controller->runAction('images');
        } finally {
            self::assertSame([], glob($this->tempPath.'/*'));
        }
    }

    private function resolveExportRoute(string $path, UrlManager $urlManager, GeneralConfig $generalConfig): string
    {
        $request = $this->createPartialMock(Request::class, [
            'getMethod',
            'getPathInfo',
            'getSegments',
            'getToken',
            'getNormalizedContentType',
            'getParam',
        ]);
        $request->generalConfig = $generalConfig;
        $request->method('getMethod')->willReturn('POST');
        $request->method('getPathInfo')->willReturn($path);
        $request->method('getSegments')->willReturn(explode('/', $path));
        $request->checkIfActionRequest(checkSpecialPaths: false);

        if ($request->getIsActionRequest()) {
            return implode('/', $request->getActionSegments());
        }

        $match = $urlManager->parseRequest($request);
        self::assertIsArray($match, "/admin/{$path}");

        return $match[0];
    }

    private function controller(
        array $body,
        array $permissions = self::PERMISSIONS,
        bool $isCp = true,
        string $method = 'POST',
    ): ExportController {
        $request = $this->createConfiguredMock(Request::class, [
            'getIsCpRequest' => $isCp,
            'getIsLivePreview' => false,
            'getIsPost' => 'POST' === $method,
            'getHeaders' => new HeaderCollection(),
        ]);
        $request->method('getBodyParam')->willReturnCallback(static fn ($name) => $body[$name] ?? null);
        $identity = $this->createPartialMock(UserElement::class, ['getFullName']);
        $identity->method('getFullName')->willReturn('Survey Export QA');
        $user = $this->createConfiguredMock(User::class, ['getIdentity' => $identity, 'getIsGuest' => false]);
        $user->method('checkPermission')->willReturnCallback(static fn (string $permission) => \in_array($permission, $permissions, true));
        $path = $this->createConfiguredMock(Path::class, ['getTempPath' => $this->tempPath]);

        $app = new class($request, $user, $path) {
            public Config $config;
            public ?ExportController $controller = null;

            public ?Action $requestedAction = null;
            public ?array $requestedParams = null;

            public function __construct(private Request $request, private User $user, private Path $path) {}

            public function getConfig(): Config
            {
                return $this->config;
            }

            public function getIsLive(): bool
            {
                return true;
            }

            public function getRequest(): Request
            {
                return $this->request;
            }

            public function getUser(): User
            {
                return $this->user;
            }

            public function getPath(): Path
            {
                return $this->path;
            }
        };
        \Craft::$app = $app;
        \Yii::$app = $app;

        $controller = (new \ReflectionClass(ExportController::class))->newInstanceWithoutConstructor();
        $controller->id = 'surveys-export';
        $controller->module = new Module('freeform');
        $controller->request = $request;
        $controller->response = new Response(['charset' => 'UTF-8']);
        $controller->enableCsrfValidation = false;

        return $controller;
    }

    private function image(string $format): string
    {
        $image = imagecreatetruecolor(96, 250);
        imagefill($image, 0, 0, imagecolorallocate($image, 23, 89, 160));

        ob_start();
        if ('png' === $format) {
            imagepng($image);
        } else {
            imagejpeg($image);
        }

        return ob_get_clean();
    }
}
