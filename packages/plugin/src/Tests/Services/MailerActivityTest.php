<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Events\Mailer\AfterSendEmailEvent;
use Solspace\Freeform\Events\Mailer\BeforeSendEmailEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversNothing]
class MailerActivityTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith(['unavailable', null])]
    #[TestWith(['accepted', null])]
    #[TestWith(['rejected', ActivityContext::MAIL_REJECTED])]
    #[TestWith(['render', ActivityContext::MAIL_RENDER_FAILED])]
    #[TestWith(['recipient-exception', ActivityContext::MAIL_RECIPIENT_RESOLUTION_FAILED])]
    #[TestWith(['variables-error', ActivityContext::MAIL_VARIABLES_FAILED])]
    #[TestWith(['before', ActivityContext::MAIL_PREPARATION_FAILED])]
    #[TestWith(['cancelled', ActivityContext::MAIL_CANCELLED])]
    #[TestWith(['transport', ActivityContext::MAIL_SEND_EXCEPTION])]
    #[TestWith(['after', ActivityContext::MAIL_AFTER_SEND_FAILED])]
    #[TestWith(['missing', ActivityContext::MAIL_TEMPLATE_MISSING])]
    #[TestWith(['recipients', ActivityContext::MAIL_NO_RECIPIENTS])]
    public function testNotificationOutcomeRecordsSafeStageWithoutRecipientOrExceptionText(string $scenario, ?int $reason): void
    {
        $previousApp = \Craft::$app;
        $previousYiiApp = \Yii::$app;
        $events = [];
        $activity = $this->createMock(ActivityService::class);
        $activity->method('record')->willReturnCallback(static function ($event, $formId, $submissionId, $metadata) use (&$events) {
            $events[] = [$event, $formId, $submissionId, $metadata];
        });
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        app()->instance(Freeform::class, $plugin);
        if ('unavailable' === $scenario) {
            $plugin->method('__get')->with('activity')->willThrowException(new \RuntimeException('Diagnostics unavailable'));
        } else {
            $plugin->method('__get')->with('activity')->willReturn($activity);
        }
        \Yii::$app = (object) ['loadedModules' => [Freeform::class => $plugin]];
        $view = new class {
            public string $mode = 'cp';

            public function getTemplateMode(): string
            {
                return $this->mode;
            }

            public function setTemplateMode(string $mode): void
            {
                $this->mode = $mode;
            }
        };
        $transport = new class($scenario) {
            public int $calls = 0;

            public function __construct(private string $scenario) {}

            public function send($message): bool
            {
                ++$this->calls;
                if ('transport' === $this->scenario) {
                    throw new \RuntimeException('Transport failed: password=SECRET');
                }

                return 'rejected' !== $this->scenario;
            }
        };
        \Craft::$app = (object) ['view' => $view, 'mailer' => $transport];

        try {
            $mailer = $this->getMockBuilder(MailerService::class)->disableOriginalConstructor()->onlyMethods(['processRecipients', 'compileTwigVariables', 'compileMessage'])->getMock();
            $recipientResolution = $mailer->method('processRecipients');
            if ('recipient-exception' === $scenario) {
                $recipientResolution->willThrowException(new \RuntimeException('Private answer password=SECRET'));
            } else {
                $recipientResolution->willReturn('recipients' === $scenario ? [] : ['private@example.test']);
            }
            $variables = $mailer->method('compileTwigVariables');
            if ('variables-error' === $scenario) {
                $variables->willThrowException(new \TypeError('Private answer password=SECRET'));
            } else {
                $variables->willReturn([]);
            }
            $message = $this->createStub(CraftMessageAdapter::class);
            $message->method('setTo')->willReturnSelf();
            $message->method('send')->willReturnCallback(static fn () => $transport->send($message));
            if ('render' === $scenario) {
                $mailer->expects(self::once())->method('compileMessage')->willThrowException(new \RuntimeException('Template failed: password=SECRET'));
            } else {
                $mailer->expects(\in_array($scenario, ['missing', 'recipients', 'recipient-exception', 'variables-error'], true) ? self::never() : self::once())->method('compileMessage')->willReturn($message);
            }
            $dispatcher = app(FreeformDispatcher::class);
            foreach (['before' => BeforeSendEmailEvent::class, 'after' => AfterSendEmailEvent::class] as $stage => $event) {
                if ($scenario === $stage) {
                    $dispatcher->listen($event, static fn () => throw new \RuntimeException('Handler failed: password=SECRET'));
                }
            }
            if ('cancelled' === $scenario) {
                $dispatcher->listen(BeforeSendEmailEvent::class, static function (BeforeSendEmailEvent $event) { $event->isValid = false; });
            }
            $form = $this->createStub(Form::class);
            $form->method('getId')->willReturn(12);
            $template = $this->createStub(NotificationTemplate::class);
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects(null !== $reason && 'cancelled' !== $scenario ? self::once() : self::never())
                ->method('error')
                ->with(self::callback(static fn ($title) => !str_contains($title, 'Private answer')), self::callback(static function (array $context) use ($reason): bool {
                    self::assertTrue($context['activityRecorded']);
                    self::assertSame($reason, $context['reasonCode']);
                    self::assertStringNotContainsString('private@example.test', json_encode($context));

                    return true;
                }))
            ;
            $count = $mailer->sendEmail($form, new RecipientCollection(), 'missing' === $scenario ? null : $template, logger: $logger);
            self::assertSame(\in_array($scenario, ['accepted', 'unavailable', 'after'], true) ? 1 : 0, $count);
            self::assertSame('cp', $view->mode);
            if ('unavailable' === $scenario) {
                self::assertSame([], $events);
                self::assertSame(1, $transport->calls);

                return;
            }
            self::assertCount('after' === $scenario ? 2 : 1, $events);
            $last = $events[array_key_last($events)];
            self::assertSame('cancelled' === $scenario ? 'email-skipped' : (null === $reason ? 'email-sent' : 'email-error'), $last[0]);
            self::assertSame($reason, $last[3]['reasonCode'] ?? null);
            self::assertStringNotContainsString('SECRET', json_encode($events));
            self::assertStringNotContainsString('Private answer', json_encode($events));
            self::assertStringNotContainsString('private@example.test', json_encode($events));
            self::assertSame(\in_array($scenario, ['accepted', 'rejected', 'transport', 'after'], true) ? 1 : 0, $transport->calls);
        } finally {
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYiiApp;
        }
    }
}
