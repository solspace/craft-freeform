<?php

namespace Solspace\Freeform\Tests\Services;

use craft\mail\Mailer;
use craft\mail\Message;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityPresentation;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\MailerService;
use Symfony\Component\Mailer\Exception\TransportException;

#[CoversNothing]
class MailerActivityTest extends TestCase
{
    #[TestWith(['unavailable', null])]
    #[TestWith(['accepted', null])]
    #[TestWith(['rejected', ActivityContext::MAIL_REJECTED])]
    #[TestWith(['reported-rejection', ActivityContext::MAIL_REJECTED])]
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
        $yiiLogger = \Yii::getLogger();
        $previousLogMessages = $yiiLogger->messages;
        $previousFlushInterval = $yiiLogger->flushInterval;
        $events = [];
        $activity = $this->createMock(ActivityService::class);
        $activity->method('record')->willReturnCallback(static function ($event, $formId, $submissionId, $metadata) use (&$events) {
            $events[] = [$event, $formId, $submissionId, $metadata];
        });
        $edition = $this->createStub(EditionHelper::class);
        $edition->method('isBelow')->willReturn(true);
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['get', 'edition'])->getMock();
        if ('unavailable' === $scenario) {
            $plugin->method('get')->with('activity')->willThrowException(new \RuntimeException('Diagnostics unavailable'));
        } else {
            $plugin->method('get')->with('activity')->willReturn($activity);
        }
        $plugin->method('edition')->willReturn($edition);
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
                if ('reported-rejection' === $this->scenario) {
                    $exception = new TransportException('SMTP server with username "PRIVATEUSER": 550 Sender rejected for private@example.test; password=SECRET');
                    \Yii::warning('Error sending email: '.$exception->getMessage(), Mailer::class.'::send');
                    \Yii::error($exception, $exception::class);

                    return false;
                }

                return 'rejected' !== $this->scenario;
            }
        };
        \Craft::$app = (object) ['view' => $view, 'mailer' => $transport];

        try {
            if ('rejected' === $scenario) {
                $exception = new TransportException('An unrelated SMTP failure');
                \Yii::warning('Error sending email: '.$exception->getMessage(), Mailer::class.'::send');
                \Yii::error($exception, $exception::class);
            }
            if ('reported-rejection' === $scenario) {
                $yiiLogger->flushInterval = 1;
            }
            $mailer = $this->getMockBuilder(MailerService::class)->disableOriginalConstructor()->onlyMethods(['processRecipients', 'compileTwigVariables', 'compileMessage'])->getMock();
            $mailer->method('processRecipients')->willReturnCallback(static fn () => match ($scenario) {
                'recipients' => [],
                'recipient-exception' => throw new \RuntimeException('Private answer with private@example.test'),
                default => ['private@example.test'],
            });
            $mailer->method('compileTwigVariables')->willReturnCallback(static fn () => 'variables-error' === $scenario
                ? throw new \TypeError('Private answer with private@example.test')
                : []);
            $message = $this->createStub(Message::class);
            $message->method('setTo')->willReturnSelf();
            if ('render' === $scenario) {
                $mailer->method('compileMessage')->willThrowException(new \RuntimeException('Template failed: password=SECRET'));
            } else {
                $mailer->method('compileMessage')->willReturn($message);
            }
            foreach (['before' => MailerService::EVENT_BEFORE_SEND, 'after' => MailerService::EVENT_AFTER_SEND] as $stage => $event) {
                if ($scenario === $stage) {
                    $mailer->on($event, static fn () => throw new \RuntimeException('Handler failed: password=SECRET'));
                }
            }
            if ('cancelled' === $scenario) {
                $mailer->on(MailerService::EVENT_BEFORE_SEND, static function ($event) { $event->isValid = false; });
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
            self::assertSame(\in_array($scenario, ['accepted', 'rejected', 'reported-rejection', 'transport', 'after'], true) ? 1 : 0, $transport->calls);
            if ('reported-rejection' === $scenario) {
                self::assertSame(1, $yiiLogger->flushInterval);
                $detail = ActivityPresentation::present(['event' => $last[0], 'metadata' => $last[3], 'dateCreated' => new \DateTimeImmutable()]);
                self::assertSame('SMTP server with username [redacted]: 550 Sender rejected for p***@example.test; [secret redacted]', $detail['context']['Reason']);
            } elseif ('rejected' === $scenario) {
                self::assertNull($last[3]['diagnostics'] ?? null);
            }
        } finally {
            $yiiLogger->messages = $previousLogMessages;
            $yiiLogger->flushInterval = $previousFlushInterval;
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYiiApp;
        }
    }
}
