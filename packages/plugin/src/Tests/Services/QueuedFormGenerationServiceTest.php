<?php

namespace Solspace\Freeform\Tests\Services;

use craft\console\User as UserComponent;
use CraftCms\Cms\Config\GeneralConfig;
use CraftCms\Cms\User\Elements\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiIntegrationInterface;
use Solspace\Freeform\Integrations\AI\OpenAI\Versions\OpenAIV1;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\GenerateFormJob;
use Solspace\Freeform\Library\AI\FormGenerationStore;
use Solspace\Freeform\Library\AI\PendingFormGeneration;
use Solspace\Freeform\Library\AI\ReferenceFile;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormGenerationService;
use Solspace\Freeform\Services\QueuedFormGenerationService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use yii\di\Container;

#[CoversClass(QueuedFormGenerationService::class)]
#[CoversClass(GenerateFormJob::class)]
#[CoversClass(PermissionHelper::class)]
class QueuedFormGenerationServiceTest extends TestCase
{
    use UsesCraft6Container;

    private mixed $previousApp;
    private mixed $previousYiiApp;
    private mixed $previousContainer;
    private string $directory;
    private QueuedFormGenerationService $service;
    private FormGenerationService $generator;
    private object $queue;
    private User $user;
    private UserComponent $component;
    private User $previousIdentity;
    private bool $permitted = true;
    private AiIntegrationInterface $integration;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->previousContainer = \Craft::$container;
        $this->directory = sys_get_temp_dir().'/ff-ai-queue-'.bin2hex(random_bytes(8));
        $store = new FormGenerationStore($this->directory, 'queue-test-key');
        $this->service = $this->getMockBuilder(QueuedFormGenerationService::class)->onlyMethods(['store', 'permissionsForUser'])->getMock();
        $this->service->method('store')->willReturn($store);
        $this->service->method('permissionsForUser')->willReturnCallback(fn () => $this->permitted ? array_map('strtolower', [Freeform::PERMISSION_FORMS_CREATE, Freeform::PERMISSION_INTEGRATIONS_ACCESS, 'editSite:allowed', 'editSite:new']) : []);
        $this->generator = $this->createMock(FormGenerationService::class);
        $this->integration = $this->createMock(AiIntegrationInterface::class);
        $this->generator->method('validateRequest')->willReturnCallback(fn () => $this->integration);
        $this->user = $this->createMock(User::class);
        $this->user->id = 7;
        $this->user->active = true;
        $this->user->admin = false;
        $this->user->method('can')->willReturnCallback(fn () => $this->permitted);
        $this->previousIdentity = $this->createMock(User::class);
        $this->previousIdentity->admin = true;
        $identity = $this->previousIdentity;
        $this->component = $this->createMock(UserComponent::class);
        $this->component->method('getIdentity')->willReturnCallback(static function () use (&$identity) { return $identity; });
        $this->component->method('setIdentity')->willReturnCallback(static function ($user) use (&$identity) { $identity = $user; });
        $this->component->method('getIsAdmin')->willReturnCallback(static function () use (&$identity) { return $identity?->admin ?? false; });
        $this->component->method('checkPermission')->willReturnCallback(static function ($permission) use (&$identity) { return $identity?->can($permission) ?? false; });
        $this->queue = new class {
            public array $jobs = [];

            public function priority($priority): self
            {
                return $this;
            }

            public function delay($delay): self
            {
                return $this;
            }

            public function ttr($ttr): self
            {
                return $this;
            }

            public function push($job): string
            {
                $this->jobs[] = $job;

                return '1';
            }
        };
        app()->instance(GeneralConfig::class, new GeneralConfig());
        $queueHandler = $this->createMock(FreeformQueueHandler::class);
        $queueHandler->method('push')->willReturnCallback(function ($job, $priority = null, $delay = null, $ttr = null) {
            self::assertInstanceOf(GenerateFormJob::class, $job);
            if (null !== $ttr && property_exists($job, 'timeout')) {
                $job->timeout = $ttr;
            }
            self::assertSame(240, $job->timeout);
            $this->queue->push($job);
        });
        app()->instance(FreeformQueueHandler::class, $queueHandler);
        app()->instance(QueuedFormGenerationService::class, $this->service);
        \Craft::$app = new class($this->component, $this->user, $this->queue) {
            public object $request;
            public object $sites;

            public function __construct(private UserComponent $component, private User $user, private object $queue)
            {
                $this->sites = new class {
                    public function getEditableSites(): array
                    {
                        return [(object) ['id' => 1], (object) ['id' => 2]];
                    }

                    public function getAllSites($disabled): array
                    {
                        return [(object) ['id' => 1, 'uid' => 'allowed'], (object) ['id' => 2, 'uid' => 'denied'], (object) ['id' => 3, 'uid' => 'new']];
                    }
                };
                $this->request = new class {
                    public function getIsConsoleRequest(): bool
                    {
                        return true;
                    }
                };
            }

            public function getSites(): object
            {
                return $this->sites;
            }

            public function getIsMultiSite(): bool
            {
                return true;
            }

            public function getUser(): UserComponent
            {
                return $this->component;
            }

            public function getUsers(): object
            {
                return new class($this->user) {
                    public function __construct(private User $user) {}

                    public function getUserById($id): User
                    {
                        return $this->user;
                    }
                };
            }

            public function getQueue(): object
            {
                return $this->queue;
            }

            public function get(string $id): object
            {
                return match ($id) {
                    'user' => $this->getUser(),
                    'queue' => $this->getQueue(),
                    default => throw new \InvalidArgumentException("Unknown component: {$id}"),
                };
            }

            public array $loadedModules = [];
        };
        $plugin = $this->createMock(Freeform::class);
        app()->instance(Freeform::class, $plugin);
        $plugin->method('edition')->willReturn(new EditionHelper(Freeform::EDITION_PRO, Freeform::editions()));
        $plugin->method('__get')->with('formGeneration')->willReturn($this->generator);
        \Yii::$app = \Craft::$app;
        \Craft::$app->loadedModules = [Freeform::class => $plugin];
        \Craft::$container = new Container();
        \Craft::$container->set(QueuedFormGenerationService::class, $this->service);
        // CraftAuth identity for queue worker (previous admin, then swapped to $this->user).
        \CraftCms\Cms\craftAuth()->setUser($this->previousIdentity);
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
        \Yii::$app = $this->previousYiiApp;
        \Craft::$container = $this->previousContainer;
        foreach (glob($this->directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testStartReturnsBeforeProviderWorkAndWorkerRestoresInitiatingUserWithoutCliAdminPrivileges(): void
    {
        $form = $this->createMock(Form::class);
        $form->method('getId')->willReturn(42);
        $this->generator->expects(self::once())->method('generate')->willReturnCallback(function ($prompt, $name, $integrationUid, $timeout = 120, $files = [], $siteIds = null) use ($form) {
            $authUser = \CraftCms\Cms\craftAuth()->user();
            self::assertNotNull($authUser);
            self::assertSame($this->user->id, $authUser->id ?? $authUser->getAuthIdentifier());
            self::assertFalse(PermissionHelper::isAdmin());
            self::assertSame('private prompt', $prompt);
            self::assertCount(1, $files);
            self::assertSame(base64_encode("%PDF-1.4\n%%EOF"), $files[0]->getBase64());
            self::assertSame([1], $siteIds);
            self::assertFalse(PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE_INDIVIDUAL));

            return $form;
        });
        $id = str_repeat('a', 32);
        $file = ReferenceFile::restore(['name' => 'reference-1.pdf', 'mimeType' => 'application/pdf', 'data' => base64_encode("%PDF-1.4\n%%EOF")]);
        self::assertSame(['status' => 'queued'], $this->service->start(7, $id, 'private prompt', null, 'integration', [$file]));
        self::assertCount(1, $this->queue->jobs);
        self::assertStringNotContainsString('private prompt', serialize($this->queue->jobs[0]));
        self::assertSame(240, $this->queue->jobs[0]->timeout);
        $this->queue->jobs[0]->execute($this->queue);
        self::assertSame(['status' => 'complete', 'formId' => 42], $this->service->status(7, $id));
        self::assertSame($this->previousIdentity, \CraftCms\Cms\craftAuth()->user());
        self::assertTrue(PermissionHelper::isAdmin());
        $this->queue->jobs[0]->execute($this->queue);
    }

    public function testOpenAIStartsWithoutQueueAndResumesSameResponseUntilOneImport(): void
    {
        $this->integration = (new \ReflectionClass(OpenAIV1::class))->newInstanceWithoutConstructor();
        $form = $this->createMock(Form::class);
        $form->method('getId')->willReturn(51);
        $calls = 0;
        $this->generator->expects(self::exactly(3))->method('generate')->willReturnCallback(function ($prompt, $name, $integrationUid, $timeout, $files, $siteIds, $background) use (&$calls, $form) {
            self::assertSame([1], $siteIds);
            self::assertSame($this->user, $this->component->getIdentity());
            self::assertSame(0 === $calls ? null : 'resp_test', $background['responseId']);
            if (++$calls < 3) {
                throw new PendingFormGeneration('resp_test');
            }
            $background['onResponseReady']();

            return $form;
        });
        $id = str_repeat('d', 32);
        self::assertSame(['status' => 'running'], $this->service->start(7, $id, 'prompt', null, 'integration', []));
        self::assertSame([], $this->queue->jobs);
        self::assertSame(['status' => 'running'], $this->service->status(7, $id));
        self::assertSame(1, $calls, 'Read-only status must not execute provider work.');
        self::assertSame(['status' => 'running'], $this->service->progress(7, $id));
        self::assertSame(['status' => 'complete', 'formId' => 51], $this->service->progress(7, $id));
        self::assertSame(['status' => 'complete', 'formId' => 51], $this->service->progress(7, $id));
        self::assertSame($this->previousIdentity, $this->component->getIdentity());
    }

    public function testBrowserProgressDoesNotRunAnotherProvidersQueuedRequest(): void
    {
        $this->generator->expects(self::never())->method('generate');
        $id = str_repeat('e', 32);
        $this->service->start(7, $id, 'prompt', null, 'integration', []);
        self::assertSame(['status' => 'queued'], $this->service->progress(7, $id));
    }

    public function testRevokedPermissionStopsQueuedGeneration(): void
    {
        $this->generator->expects(self::never())->method('generate');
        $id = str_repeat('b', 32);
        $this->service->start(7, $id, 'prompt', null, 'integration', []);
        $this->permitted = false;
        $this->queue->jobs[0]->execute($this->queue);
        self::assertSame('failed', $this->service->status(7, $id)['status']);
        self::assertStringContainsString('no longer permitted', $this->service->status(7, $id)['message']);
        self::assertSame($this->previousIdentity, $this->component->getIdentity());
    }

    public function testWorkerFailureRestoresIdentityAndDoesNotExposeRawException(): void
    {
        $this->generator->method('generate')->willThrowException(new \RuntimeException('private SQL and prompt'));
        $id = str_repeat('c', 32);
        $this->service->start(7, $id, 'prompt', null, 'integration', []);
        $this->queue->jobs[0]->execute($this->queue);
        self::assertSame(['status' => 'failed', 'message' => ''], $this->service->status(7, $id));
        self::assertSame($this->previousIdentity, $this->component->getIdentity());
        self::assertTrue(PermissionHelper::isAdmin());
    }
}
