<?php

namespace Solspace\Freeform\Tests\Jobs;

use craft\behaviors\CustomFieldBehavior;
use craft\config\GeneralConfig;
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
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\SettingsService;
use yii\base\Behavior;
use yii\di\Container;

#[CoversClass(SendNotificationsJob::class)]
class SendNotificationsJobTest extends TestCase
{
    #[TestWith([false, true])]
    #[TestWith([true, true])]
    #[TestWith([true, false])]
    public function testInlineAndQueuedFailuresUseTypedActivity(bool $queued, bool $hasRecipients): void
    {
        $activity = $this->createMock(ActivityService::class);
        $reason = $hasRecipients ? ActivityContext::MAIL_VARIABLES_FAILED : ActivityContext::MAIL_NO_RECIPIENTS;
        $activity->expects(self::once())->method('record')->with(
            'email-error',
            12,
            $hasRecipients ? 0 : 42,
            self::callback(static fn (array $data) => $reason === $data['reasonCode'] && 2 === $data['siteId']),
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
        $mailer = new MailerService([], $this->createStub(RuleValidator::class));
        $mailer->on(MailerService::EVENT_BEFORE_RENDER, static fn () => throw new \TypeError('Private form answer'));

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
            public string $language = 'en';
            public object $user;

            public function __construct(private Queue $queue)
            {
                $this->user = new class {
                    public function getId(): ?int
                    {
                        return null;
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

            public function setCurrentSite(int $siteId): void
            {
                $this->siteId = $siteId;
            }

            public function getCurrentSite(): object
            {
                return $this->getSiteById($this->siteId);
            }

            public function getSiteById(int $siteId): object
            {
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
                'siteId' => 2,
                'recipients' => $hasRecipients ? RecipientCollection::fromArray(['visitor@example.test']) : null,
                'template' => new NotificationTemplate(),
            ]));
            if ($queued) {
                self::assertInstanceOf(SendNotificationsJob::class, $queuedJob);
                $queuedJob->execute($queue);
            }
            self::assertSame(1, $app->siteId);
            self::assertSame('en', $app->language);
        } finally {
            \Craft::$app = $originalApp;
            \Yii::$app = $originalYii;
            \Craft::$container = $originalContainer;
            \Yii::$container = $originalYiiContainer;
        }
    }
}
