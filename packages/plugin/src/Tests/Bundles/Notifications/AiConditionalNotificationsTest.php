<?php

namespace Solspace\Freeform\Tests\Bundles\Notifications;

use craft\queue\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\IntegrationsBundle;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Notifications\NotificationsBundle;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTypesProvider;
use Solspace\Freeform\Bundles\Notifications\SendListeners\ConditionalNotifications;
use Solspace\Freeform\Bundles\Rules\ConditionValidator;
use Solspace\Freeform\Bundles\Rules\Types\NotificationRuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiBundle;
use Solspace\Freeform\Integrations\AI\AiIntegrationInterface;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners\EmailOverrides;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\FormJobInterface;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\ProcessAiFieldsJob;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\DataObjects\DisabledFunctionality;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Rules\Condition;
use Solspace\Freeform\Library\Rules\ConditionCollection;
use Solspace\Freeform\Library\Rules\Types\NotificationRule;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;
use Solspace\Freeform\Services\Ai\AiService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\SubmissionsService;
use yii\base\Event;

#[CoversNothing]
class AiConditionalNotificationsTest extends TestCase
{
    #[TestWith([false, 'Other', true])]
    #[TestWith([true, 'Other', true])]
    #[TestWith([false, 'Other', true, true])]
    #[TestWith([true, 'Other', true, true])]
    #[TestWith([false, null, true])]
    #[TestWith([true, null, true])]
    #[TestWith([false, null, true, true])]
    #[TestWith([true, null, true, true])]
    #[TestWith([true, 'Other', false])]
    public function testOnlyAiDependentRulesWaitForClassification(bool $queueAi, ?string $result, bool $stored, bool $queueEmail = false): void
    {
        $originalCraft = \Craft::$app;
        $originalYii = \Yii::$app;
        $trace = [];
        $queue = $this->createMock(Queue::class);
        $queue->method('priority')->willReturnSelf();
        $queue->method('delay')->willReturnSelf();
        $queue->method('ttr')->willReturnSelf();
        $queuedJob = null;
        $background = $queueAi && $stored;
        $recordEmail = static function (SendNotificationsJob $job) use (&$trace, $result, $background): void {
            self::assertSame(1, $job->siteId);
            self::assertSame($background && 1 === $job->notificationId ? null : $result, $job->postedData['classification']);
            $trace[] = $job->notificationId;
        };
        $queue->expects(self::exactly((int) $background + ($queueEmail ? 2 : 0)))->method('push')->willReturnCallback(
            static function (ProcessAiFieldsJob|SendNotificationsJob $job) use (&$queuedJob, $recordEmail): string {
                if ($job instanceof ProcessAiFieldsJob) {
                    $queuedJob = unserialize(serialize($job));
                } else {
                    $recordEmail($job);
                }

                return '1';
            }
        );
        $app = new AiConditionalNotificationsApp($queue);
        \Craft::$app = $app;

        $integration = $this->createStub(AiIntegrationInterface::class);
        [$requestForm, $aiField, $ordinaryField] = $this->createForm($integration);
        [$workerForm] = $this->createForm($integration);
        $forms = $this->createMock(FormsService::class);
        $forms->expects($background ? self::once() : self::never())->method('getFormById')->with(12, 'request')->willReturn($workerForm);
        $submission = $this->createMock(Submission::class);
        $submission->id = $stored ? 42 : null;
        $submission->formId = 12;
        $submission->siteId = 1;
        $submission->expects($stored && null !== $result ? self::once() : self::never())
            ->method('saveFormFields')->with(['classification'])->willReturn(true)
        ;
        $storedValues = ['classification' => null, 'message' => 'Test'];
        $submission->method('getFormFieldValues')->willReturnCallback(static function () use (&$storedValues): array {
            return $storedValues;
        });
        $submission->method('setFormFieldValues')->willReturnCallback(static function (array $values) use (&$storedValues, $submission): Submission {
            $storedValues = $values + $storedValues;

            return $submission;
        });
        $submissions = $this->createPartialMock(SubmissionsService::class, ['getSubmissionById']);
        $submissions->method('getSubmissionById')->with(42)->willReturn($submission);
        $ai = $this->createPartialMock(AiService::class, ['processAiField']);
        $ai->expects(self::once())->method('processAiField')->willReturnCallback(
            static function (Form $form) use (&$trace, $result, $background, $workerForm, $requestForm, $app): ?string {
                self::assertSame($background ? $workerForm : $requestForm, $form);
                self::assertSame(1, $app->getCurrentSite()->id);
                $trace[] = 'classification';

                return $result;
            },
        );
        $mailer = $this->createStub(MailerService::class);
        $plugin = $this->createPartialMock(Freeform::class, ['__get']);
        $plugin->method('__get')->willReturnMap([
            ['ai', $ai],
            ['forms', $forms],
            ['submissions', $submissions],
            ['mailer', $mailer],
        ]);
        \Yii::$app = (object) ['loadedModules' => [Freeform::class => $plugin]];

        $settings = $this->createStub(SettingsService::class);
        $settings->method('isAiFieldQueueEnabled')->willReturn($queueAi);
        $settings->method('isNotificationQueueEnabled')->willReturn($queueEmail);
        if ($queueEmail) {
            $handler = new FreeformQueueHandler($settings);
        } else {
            $handler = $this->getMockBuilder(FreeformQueueHandler::class)
                ->setConstructorArgs([$settings])
                ->onlyMethods(['executeNotificationJob'])
                ->getMock()
            ;
            $handler->expects(self::exactly(2))->method('executeNotificationJob')->willReturnCallback($recordEmail);
        }
        $provider = $this->createStub(NotificationsProvider::class);
        $provider->method('getByFormAndClass')->willReturn([
            $this->createNotification(1, $ordinaryField, Condition::TYPE_EQUALS, 'Test'),
            $this->createNotification(2, $aiField, Condition::TYPE_EQUALS, 'Other'),
            $this->createNotification(3, $aiField, Condition::TYPE_IS_EMPTY, ''),
        ]);
        $integrationProvider = $this->createStub(FormIntegrationsProvider::class);
        $factories = [
            NotificationsBundle::class => static fn () => new NotificationsBundle(),
            IntegrationsBundle::class => static fn () => new AiBundle($ai, $integrationProvider, $handler, $settings),
        ];
        // Start with notifications discovered first, then apply the same priority ordering as BundleLoader.
        uksort($factories, static fn (string $left, string $right) => $left::getPriority() <=> $right::getPriority());
        $bundles = array_map(static fn (callable $factory) => $factory(), $factories);
        $aiBundle = $bundles[IntegrationsBundle::class];
        $notifications = $bundles[NotificationsBundle::class];
        $listener = new ConditionalNotifications($provider, new NotificationRuleValidator(new ConditionValidator()), $handler);

        try {
            $submissions->postProcessSubmission($requestForm, $submission);
            $expectedAiNotification = null === $result ? 3 : 2;
            if ($background) {
                self::assertSame([1], $trace);
                self::assertSame([2, 3], $queuedJob->conditionalNotificationIds);
                $app->setCurrentSite(2);
                $app->language = 'fr';
                $queuedJob->execute($queue);
                self::assertSame([1, 'classification', $expectedAiNotification], $trace);
                self::assertSame(2, $app->getCurrentSite()->id);
                self::assertSame('fr', $app->language);
            } else {
                self::assertSame(['classification', 1, $expectedAiNotification], $trace);
            }
        } finally {
            Event::off(IntegrationsService::class, IntegrationsService::EVENT_REGISTER_INTEGRATION_TYPES, [$aiBundle, 'registerTypes']);
            Event::off(FormJobInterface::class, FormJobInterface::EVENT_PROCESS_POSTED_DATA, [$aiBundle, 'addAiValuesToJobPostedData']);
            Event::off(Submission::class, Submission::EVENT_PROCESS_SUBMISSION, [$aiBundle, 'handleIntegrations']);
            Event::off(Submission::class, Submission::EVENT_PROCESS_SUBMISSION, [$notifications, 'sendNotifications']);
            Event::off(NotificationTypesProvider::class, NotificationTypesProvider::EVENT_REGISTER_NOTIFICATION_TYPES, [$notifications, 'registerNotificationTypes']);
            Event::off(Form::class, Form::EVENT_SEND_NOTIFICATIONS, [$listener, 'sendToRecipients']);
            Event::off(ProcessAiFieldsJob::class, ProcessAiFieldsJob::EVENT_SEND_CONDITIONAL_NOTIFICATIONS, [$listener, 'sendToRecipients']);
            Event::off(MailerService::class, MailerService::EVENT_BEFORE_SEND, [$listener, 'checkRulesBeforeSend']);
            \Craft::$app = $originalCraft;
            \Yii::$app = $originalYii;
        }
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testOnlyFormMonitorTestSubmissionsBypassTheAiQueue(bool $isTestSubmission): void
    {
        $form = $this->createStub(Form::class);
        $forms = $this->createStub(FormsService::class);
        $forms->method('getFormById')->willReturn($form);
        $monitor = $this->createMock(FormMonitorProvider::class);
        $monitor->expects(self::once())->method('isRequestFromFormMonitor')->with($form)->willReturn($isTestSubmission);
        $overrides = new EmailOverrides($monitor, $forms);

        try {
            $event = new QueueJobEvent(new ProcessAiFieldsJob(['formId' => 12]));
            Event::trigger(FreeformQueueHandler::class, FreeformQueueHandler::EVENT_BEFORE_QUEUE_JOB, $event);
            self::assertSame(!$isTestSubmission, $event->shouldQueue());
        } finally {
            Event::off(SendNotificationsJob::class, SendNotificationsJob::EVENT_PREPARE_NOTIFICATION_JOB, [$overrides, 'handleJobPreparation']);
            Event::off(FreeformQueueHandler::class, FreeformQueueHandler::EVENT_BEFORE_QUEUE_JOB, [$overrides, 'handleQueueJob']);
            Event::off(MailerService::class, MailerService::EVENT_BEFORE_SEND, [$overrides, 'handleEmails']);
        }
    }

    private function createForm(AiIntegrationInterface $integration): array
    {
        $aiValue = null;
        $ai = $this->createStub(AiField::class);
        $ai->method('getHandle')->willReturn('classification');
        $ai->method('getIntegration')->willReturn($integration);
        $ai->method('getValue')->willReturnCallback(static function () use (&$aiValue): ?string {
            return $aiValue;
        });
        $ordinary = $this->createStub(FieldInterface::class);
        $ordinary->method('getHandle')->willReturn('message');
        $ordinary->method('getValue')->willReturn('Test');
        $fields = new FieldCollection([$ai, $ordinary]);
        $layout = $this->createStub(FormLayout::class);
        $layout->method('getFields')->willReturnCallback(static fn (?string $type = null) => $fields->getList($type));
        $form = $this->createConfiguredStub(Form::class, [
            'getId' => 12,
            'isDisabled' => new DisabledFunctionality(),
            'getFields' => new FieldCollection([$ordinary]),
            'getLayout' => $layout,
        ]);
        $form->method('get')->willReturnCallback(static fn (FieldInterface $field) => 'classification' === $field->getHandle() ? $ai : $ordinary);
        $form->method('setFieldValues')->willReturnCallback(static function (array $values) use (&$aiValue, $form): Form {
            $aiValue = $values['classification'];

            return $form;
        });

        return [$form, $ai, $ordinary];
    }

    private function createNotification(int $id, FieldInterface $field, string $operator, string $value): Conditional
    {
        $conditions = new ConditionCollection();
        $conditions->add(new Condition((string) $id, $field, $operator, $value));

        return $this->createConfiguredStub(Conditional::class, [
            'getId' => $id,
            'getRule' => new NotificationRule($id, (string) $id, NotificationRule::COMBINATOR_OR, $conditions),
            'getRecipients' => RecipientCollection::fromArray(['test@example.test']),
            'getTemplate' => new NotificationTemplate(),
        ]);
    }
}

class AiConditionalNotificationsApp
{
    public string $language = 'en';
    private int $siteId = 1;

    public function __construct(private Queue $queue) {}

    public function getQueue(): Queue
    {
        return $this->queue;
    }

    public function getSites(): self
    {
        return $this;
    }

    public function getCurrentSite(): object
    {
        return $this->getSiteById($this->siteId);
    }

    public function getSiteById(int $id): object
    {
        return (object) ['id' => $id, 'handle' => 'request', 'language' => 'en'];
    }

    public function setCurrentSite(int $id): void
    {
        $this->siteId = $id;
    }
}
