<?php

namespace Solspace\Freeform\Tests\Bundles\Notifications;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Notifications\NotificationsBundle;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Bundles\Notifications\SendListeners\ConditionalNotifications;
use Solspace\Freeform\Bundles\Rules\ConditionValidator;
use Solspace\Freeform\Bundles\Rules\Types\NotificationRuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\SendDeferredConditionalNotificationsEvent;
use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiIntegrationInterface;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners\EmailOverrides;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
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
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\SubmissionProcessingService;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;

#[CoversNothing]
class AiConditionalNotificationsTest extends TestCase
{
    use UsesFreeformDispatcher;

    #[TestWith(['Other', true])]
    #[TestWith([null, true])]
    #[TestWith(['Other', false])]
    #[TestWith([null, false])]
    public function testConditionalRulesSeeCompletedAiResults(?string $result, bool $stored): void
    {
        $integration = $this->createStub(AiIntegrationInterface::class);
        $integration->method('isEnabled')->willReturn(true);
        [$form, $aiField, $ordinaryField] = $this->createForm($integration);
        $submission = $this->createMock(Submission::class);
        $submission->id = $stored ? 42 : null;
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
        $trace = [];
        $ai = $this->createPartialMock(AiService::class, ['processAiField']);
        $ai->expects(self::once())->method('processAiField')->with($form, $integration, $aiField)
            ->willReturnCallback(static function () use (&$trace, $result): ?string {
                $trace[] = 'classification';

                return $result;
            })
        ;
        $mailer = $this->createStub(MailerService::class);
        $plugin = $this->createStub(Freeform::class);
        $plugin->method('__get')->willReturnMap([['mailer', $mailer]]);
        app()->instance(Freeform::class, $plugin);

        $handler = $this->createMock(FreeformQueueHandler::class);
        $handler->expects(self::exactly(2))->method('executeNotificationJob')
            ->willReturnCallback(static function (SendNotificationsJob $job) use (&$trace, $result): void {
                self::assertSame(1, $job->siteId);
                self::assertSame($result, $job->postedData['classification']);
                $trace[] = $job->notificationId;
            })
        ;
        $provider = $this->createStub(NotificationsProvider::class);
        $provider->method('getByFormAndClass')->willReturn([
            $this->createNotification(1, $ordinaryField, Condition::TYPE_EQUALS, 'Test'),
            $this->createNotification(2, $aiField, Condition::TYPE_EQUALS, 'Other'),
            $this->createNotification(3, $aiField, Condition::TYPE_IS_EMPTY, ''),
        ]);
        new NotificationsBundle($this->dispatcher);
        new ConditionalNotifications($provider, new NotificationRuleValidator(new ConditionValidator()), $handler, $this->dispatcher);

        (new SubmissionProcessingService($ai))->process($form, $submission);

        self::assertSame(['classification', 1, null === $result ? 3 : 2], $trace);
    }

    public function testDeferredLegacyJobSendsOnlyItsNamedConditionalNotifications(): void
    {
        $integration = $this->createStub(AiIntegrationInterface::class);
        [$form, , $ordinaryField] = $this->createForm($integration);
        $provider = $this->createStub(NotificationsProvider::class);
        $provider->method('getByFormAndClass')->willReturn([
            $this->createNotification(1, $ordinaryField, Condition::TYPE_EQUALS, 'Test'),
            $this->createNotification(2, $ordinaryField, Condition::TYPE_EQUALS, 'Test'),
        ]);
        $handler = $this->createMock(FreeformQueueHandler::class);
        $handler->expects(self::once())->method('executeNotificationJob')->with(
            self::callback(static fn (SendNotificationsJob $job): bool => 2 === $job->notificationId),
        );
        new ConditionalNotifications($provider, new NotificationRuleValidator(new ConditionValidator()), $handler, $this->dispatcher);

        $this->dispatcher->dispatch(new SendDeferredConditionalNotificationsEvent(
            $form,
            $this->createStub(Submission::class),
            $this->createStub(MailerService::class),
            1,
            conditionalNotificationIds: [2],
        ));
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testOnlyFormMonitorTestSubmissionsBypassTheAiQueue(bool $isTestSubmission): void
    {
        $form = $this->createStub(Form::class);
        $forms = $this->createConfiguredStub(FormsService::class, ['getFormById' => $form]);
        $monitor = $this->createMock(FormMonitorProvider::class);
        $monitor->expects(self::once())->method('isRequestFromFormMonitor')->with($form)->willReturn($isTestSubmission);
        new EmailOverrides($monitor, $forms, $this->dispatcher);

        $event = $this->dispatcher->dispatch(new QueueJobEvent(new ProcessAiFieldsJob(['formId' => 12])));
        self::assertSame(!$isTestSubmission, $event->shouldQueue());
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
        $layout->method('getFields')->willReturn($fields);
        $form = $this->createConfiguredStub(Form::class, [
            'getId' => 12,
            'isDisabled' => new DisabledFunctionality(),
            'getFields' => $fields,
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
