<?php

namespace Solspace\Freeform\Tests\Bundles;

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event as SoftEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Digest\DigestBundle;
use Solspace\Freeform\Bundles\Notifications\Export\ExportNotifications;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\RefreshFeedJob;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\BridgeApplication;

#[CoversClass(DigestBundle::class)]
#[CoversClass(ExportNotifications::class)]
class BackgroundRequestsTest extends TestCase
{
    private mixed $previousApp;
    private Container $previousContainer;
    private mixed $previousFacadeApp;
    private mixed $previousYiiApp;

    protected function setUp(): void
    {
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApp = SoftEvent::getFacadeApplication();
        $app = new BridgeApplication(sys_get_temp_dir());
        $app->singleton('events', static fn ($app) => new Dispatcher($app));
        Container::setInstance($app);
        SoftEvent::clearResolvedInstances();
        SoftEvent::setFacadeApplication($app);

        $this->previousApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app ?? null;
        \Yii::$app = (object) ['loadedModules' => [], 'charset' => 'UTF-8'];
    }

    protected function tearDown(): void
    {
        SoftEvent::clearResolvedInstances();
        SoftEvent::setFacadeApplication($this->previousFacadeApp);
        Container::setInstance($this->previousContainer);
        \Craft::$app = $this->previousApp;
        \Yii::$app = $this->previousYiiApp;
    }

    public function testPreviouslyQueuedFeedJobsFinishWithoutAccessingTheRetiredFeature(): void
    {
        $job = unserialize(serialize(new RefreshFeedJob('legacy-token')));
        \Craft::$app = null;
        $job->execute(null);
        self::assertSame('legacy-token', $job->token);
    }

    public function testExportsRunOnTerminatingAfterResponse(): void
    {
        $this->setRequest(false, false);
        $contentSent = false;
        $bundle = $this->getMockBuilder(ExportNotifications::class)
            ->disableOriginalConstructor()->onlyMethods(['handleNotifications'])->getMock()
        ;
        $bundle->expects(self::once())->method('handleNotifications')
            ->willReturnCallback(static function () use (&$contentSent): void {
                self::assertTrue($contentSent);
            })
        ;
        $bundle->__construct($this->createMock(NotificationLoggerProvider::class));

        $contentSent = true;
        app()->terminate();
    }

    public function testConsoleDoesNotRegisterAutomaticExportHandler(): void
    {
        $this->setRequest(true, false);
        $bundle = $this->getMockBuilder(ExportNotifications::class)
            ->disableOriginalConstructor()->onlyMethods(['handleNotifications'])->getMock()
        ;
        $bundle->expects(self::never())->method('handleNotifications');
        $bundle->__construct($this->createMock(NotificationLoggerProvider::class));

        app()->terminate();
    }

    public function testDigestIsQueuedOnRequestHandled(): void
    {
        $this->setRequest(false, false);
        $this->setInstalledPlugin();
        $bundle = $this->getMockBuilder(DigestBundle::class)
            ->disableOriginalConstructor()->onlyMethods(['triggerDigest'])->getMock()
        ;
        $bundle->expects(self::once())->method('triggerDigest');
        $bundle->__construct();

        SoftEvent::dispatch(new RequestHandled(Request::create('/'), new Response()));
    }

    #[TestWith([true, true])]
    #[TestWith([false, false])]
    public function testDigestDoesNotRegisterForConsoleOrUninstalledPlugin(bool $console, bool $installed): void
    {
        $this->setRequest($console, false);
        $this->setInstalledPlugin($installed);
        $bundle = $this->getMockBuilder(DigestBundle::class)
            ->disableOriginalConstructor()->onlyMethods(['triggerDigest'])->getMock()
        ;
        $bundle->expects(self::never())->method('triggerDigest');
        $bundle->__construct();

        SoftEvent::dispatch(new RequestHandled(Request::create('/'), new Response()));
    }

    public function testUnusedDigestDoesNotAccessDatabaseOrQueue(): void
    {
        $this->setRequest(false, false);
        $settings = $this->createMock(SettingsService::class);
        $settings->method('getDigestRecipients')->willReturn(new RecipientCollection());
        $settings->method('getClientDigestRecipients')->willReturn(new RecipientCollection());
        $plugin = $this->createMock(Freeform::class);
        $plugin->isInstalled = true;
        $plugin->method('__get')->willReturnMap([
            ['settings', $settings],
        ]);
        app()->instance(Freeform::class, $plugin);

        new DigestBundle();
        SoftEvent::dispatch(new RequestHandled(Request::create('/'), new Response()));
        self::assertTrue(true);
    }

    private function setRequest(bool $console, bool $cp): void
    {
        $request = new class($console, $cp) {
            public function __construct(private bool $console, private bool $cp) {}

            public function getIsConsoleRequest(): bool
            {
                return $this->console;
            }

            public function getIsCpRequest(): bool
            {
                if ($this->console) {
                    throw new \LogicException('Console requests cannot check the CP route.');
                }

                return $this->cp;
            }
        };

        \Craft::$app = new class($request) {
            public ?object $db = null;

            public function __construct(public object $request) {}

            public function getRequest(): object
            {
                return $this->request;
            }
        };
    }

    private function setInstalledPlugin(bool $installed = true): void
    {
        $plugin = $this->createMock(Freeform::class);
        $plugin->isInstalled = $installed;
        app()->instance(Freeform::class, $plugin);
    }
}
