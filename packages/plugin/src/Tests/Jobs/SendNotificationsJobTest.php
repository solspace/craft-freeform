<?php

namespace Solspace\Freeform\Tests\Jobs;

use craft\behaviors\CustomFieldBehavior;
use craft\config\GeneralConfig;
use craft\mail\Message;
use craft\queue\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Form\Settings\Implementations\GeneralSettings;
use Solspace\Freeform\Form\Settings\Settings as FormSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Library\Mailing\RetryableNotificationPreparationException;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\SettingsService;
use yii\base\Behavior;
use yii\base\InvalidArgumentException;
use yii\di\Container;

#[CoversClass(SendNotificationsJob::class)]
class SendNotificationsJobTest extends TestCase
{
    #[TestWith([false, true])]
    #[TestWith([true, true])]
    #[TestWith([true, false])]
    #[TestWith([false, true, true])]
    #[TestWith([true, true, true])]
    #[TestWith([false, false, false, true])]
    #[TestWith([true, false, false, true])]
    public function testInlineAndQueuedFailuresUseTypedActivity(bool $queued, bool $hasRecipients, bool $retryable = false, bool $siteDeleted = false): void
    {
        $activity = $this->createMock(ActivityService::class);
        $reason = match (true) {
            $siteDeleted => ActivityContext::MAIL_FORM_RESOLUTION_FAILED,
            $hasRecipients => ActivityContext::MAIL_VARIABLES_FAILED,
            default => ActivityContext::MAIL_NO_RECIPIENTS,
        };
        $siteId = $siteDeleted ? 3 : 2;
        $recover = $queued && $retryable;
        $events = [];
        $activity->expects(self::exactly($recover ? 2 : 1))->method('record')->willReturnCallback(
            static function ($event, $formId, $submissionId, $data) use (&$events, $reason, $hasRecipients, $siteId): void {
                $events[] = $event;
                self::assertSame(12, $formId);
                self::assertSame($hasRecipients ? 0 : 42, $submissionId);
                self::assertSame($siteId, $data['siteId']);
                self::assertSame('email-error' === $event ? $reason : null, $data['reasonCode'] ?? null);
            },
        );

        $settings = $this->createConfiguredStub(SettingsService::class, ['isNotificationQueueEnabled' => $queued]);
        $fields = new FieldCollection();
        $layout = $this->createConfiguredStub(FormLayout::class, ['getFields' => $fields]);
        $general = new GeneralSettings();
        $general->submissionTitle = 'Queued test';
        $formSettings = $this->createConfiguredStub(FormSettings::class, ['getGeneral' => $general]);
        $form = $this->createConfiguredStub(Form::class, [
            'getId' => 12, 'getSiteId' => 2, 'getLayout' => $layout, 'getFields' => $fields, 'getSettings' => $formSettings,
        ]);
        $forms = $this->createConfiguredStub(FormsService::class, ['getFormById' => $form]);
        $mailer = $this->getMockBuilder(MailerService::class)
            ->setConstructorArgs([[], $this->createStub(RuleValidator::class)])
            ->onlyMethods(['compileMessage'])->getMock()
        ;
        $mailer->expects($recover ? self::once() : self::never())->method('compileMessage')->willReturn($this->createStub(Message::class));
        $failBeforeRender = static function () use ($retryable): void {
            if ($retryable) {
                throw new \RuntimeException('Private form answer');
            }

            throw new \TypeError('Private form answer');
        };
        $mailer->on(MailerService::EVENT_BEFORE_RENDER, $failBeforeRender);

        $plugin = $this->createPartialMock(Freeform::class, ['get', '__get', 'edition']);
        $plugin->method('get')->with('activity')->willReturn($activity);
        $plugin->method('__get')->willReturnMap([['forms', $forms], ['mailer', $mailer]]);
        $plugin->method('edition')->willReturn($this->createConfiguredStub(EditionHelper::class, ['isBelow' => true]));
        $logger = $this->createConfiguredStub(NotificationLoggerProvider::class, ['getLogger' => new NullLogger()]);

        $queue = $this->createMock(Queue::class);
        $queue->method('priority')->willReturnSelf();
        $queue->method('delay')->willReturnSelf();
        $queue->method('ttr')->willReturnSelf();
        $queuedJob = null;
        $queue->expects($queued ? self::once() : self::never())->method('push')->willReturnCallback(
            static function (SendNotificationsJob $job) use (&$queuedJob): string {
                $queuedJob = unserialize(serialize($job));

                return '1';
            },
        );
        $app = new class($queue) {
            public int $siteId = 1;
            public string $language = 'en-CA';
            public object $user;
            public object $view;
            public object $mailer;

            public function __construct(private Queue $queue)
            {
                $this->user = new class {
                    public function getId(): ?int
                    {
                        return null;
                    }
                };
                $this->view = new class {
                    private string $mode = 'cp';

                    public function getTemplateMode(): string
                    {
                        return $this->mode;
                    }

                    public function setTemplateMode(string $mode): void
                    {
                        $this->mode = $mode;
                    }
                };
                $this->mailer = new class {
                    public int $calls = 0;

                    public function send(Message $message): bool
                    {
                        ++$this->calls;

                        return true;
                    }
                };
            }

            public function getQueue(): Queue
            {
                return $this->queue;
            }

            public function getConfig(): self
            {
                return $this;
            }

            public function getGeneral(): GeneralConfig
            {
                return new GeneralConfig();
            }

            public function getLoadingConfigFile(): ?string
            {
                return null;
            }

            public function getSites(): self
            {
                return $this;
            }

            public function setCurrentSite(int|object $site): void
            {
                $site = \is_int($site) ? $this->getSiteById($site, false) : $site;
                if (!$site) {
                    throw new InvalidArgumentException('Invalid site');
                }

                $this->siteId = $site->id;
            }

            public function getCurrentSite(): object
            {
                return $this->getSiteById($this->siteId);
            }

            public function getSiteById(int $siteId, bool $withDisabled = true): ?object
            {
                if (3 === $siteId) {
                    return null;
                }

                return (object) ['id' => $siteId, 'handle' => 'site-'.$siteId, 'language' => 1 === $siteId ? 'en' : 'fr'];
            }
        };

        $originalApp = \Craft::$app;
        $originalYii = \Yii::$app;
        $originalContainer = \Craft::$container;
        $originalYiiContainer = \Yii::$container;
        \Craft::$app = $app;
        \Yii::$app = (object) ['loadedModules' => [Freeform::class => $plugin]];
        \Craft::$container = \Yii::$container = new Container();
        \Yii::$container->setSingleton(CustomFieldBehavior::class, new class extends Behavior {
            public bool $canSetProperties = false;
        });
        \Craft::$container->setSingleton(NotificationsProvider::class, $this->createStub(NotificationsProvider::class));
        \Craft::$container->setSingleton(NotificationLoggerProvider::class, $logger);

        try {
            (new FreeformQueueHandler($settings))->executeNotificationJob(new SendNotificationsJob([
                'formId' => 12,
                'submissionId' => $hasRecipients ? null : 42,
                'siteId' => $siteId,
                'recipients' => $hasRecipients ? RecipientCollection::fromArray(['visitor@example.test']) : null,
                'template' => new NotificationTemplate(),
            ]));
            if ($queued) {
                self::assertInstanceOf(SendNotificationsJob::class, $queuedJob);

                try {
                    $queuedJob->execute($queue);
                    self::assertFalse($retryable, 'A retryable preparation failure must reach the queue.');
                } catch (RetryableNotificationPreparationException $exception) {
                    self::assertTrue($retryable);
                    self::assertSame('Notification variables could not be prepared', $exception->getMessage());
                    self::assertNull($exception->getPrevious());
                    self::assertTrue($queuedJob->canRetry(1, $exception));
                    self::assertFalse($queuedJob->canRetry(2, $exception));
                    self::assertSame(0, $app->mailer->calls);

                    $mailer->off(MailerService::EVENT_BEFORE_RENDER, $failBeforeRender);
                    $queuedJob->execute($queue);
                }
            }
            self::assertSame($recover ? ['email-error', 'email-sent'] : ['email-error'], $events);
            self::assertSame($recover ? 1 : 0, $app->mailer->calls);
            self::assertSame(1, $app->siteId);
            self::assertSame('en-CA', $app->language);
        } finally {
            \Craft::$app = $originalApp;
            \Yii::$app = $originalYii;
            \Craft::$container = $originalContainer;
            \Yii::$container = $originalYiiContainer;
        }
    }
}
