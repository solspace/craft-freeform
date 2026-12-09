<?php

namespace Solspace\Freeform\Tests\Events\Mailer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Mailer\AfterSendEmailEvent;
use Solspace\Freeform\Events\Mailer\BeforeSendEmailEvent;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Events\Mailer\SendEmailEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RenderEmailEvent::class)]
#[CoversClass(SendEmailEvent::class)]
#[CoversClass(BeforeSendEmailEvent::class)]
#[CoversClass(AfterSendEmailEvent::class)]
class MailerNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            RenderEmailEvent::class,
            SendEmailEvent::class,
            BeforeSendEmailEvent::class,
            AfterSendEmailEvent::class,
        ] as $class) {
            self::assertFalse(is_subclass_of($class, Event::class), $class);
        }

        self::assertTrue(is_subclass_of(SendEmailEvent::class, CancelableEvent::class));
        self::assertTrue(is_subclass_of(BeforeSendEmailEvent::class, SendEmailEvent::class));
        self::assertTrue(is_subclass_of(AfterSendEmailEvent::class, SendEmailEvent::class));
    }

    public function testRenderEventListenersMutateTwigVariables(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(RenderEmailEvent::class, static function (RenderEmailEvent $event): void {
            $event->setTwigVariable('general', ['siteName' => 'Example']);
        });
        $dispatcher->listen(RenderEmailEvent::class, static function (RenderEmailEvent $event): void {
            $event->addBatch(['a' => 1, 'b' => 2]);
        });

        $event = $dispatcher->dispatch(
            new RenderEmailEvent($this->form(), $this->template(), ['existing' => true]),
        );

        self::assertSame(
            ['existing' => true, 'general' => ['siteName' => 'Example'], 'a' => 1, 'b' => 2],
            $event->getTwigVariables(),
        );
        self::assertSame(['siteName' => 'Example'], $event->getTwigVariable('general'));
        self::assertNull($event->getTwigVariable('missing'));
    }

    public function testRenderEventLegacyAccessorsStillWork(): void
    {
        $event = new RenderEmailEvent($this->form(), $this->template(), ['one' => 1]);
        $event->setFieldValue('two', 2);

        self::assertSame(2, $event->getFieldValue('two'));
        self::assertSame(['one' => 1, 'two' => 2], $event->getTwigVariables());
    }

    public function testBeforeSendListenerCanCancel(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(BeforeSendEmailEvent::class, static function (BeforeSendEmailEvent $event): void {
            $event->isValid = false;
        });

        $event = $dispatcher->dispatch($this->sendEvent(BeforeSendEmailEvent::class));

        self::assertFalse($event->isValid);
    }

    public function testPhasesDispatchOnlyToTheirOwnListeners(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];

        $dispatcher->listen(BeforeSendEmailEvent::class, static function () use (&$seen): void {
            $seen[] = 'before';
        });
        $dispatcher->listen(AfterSendEmailEvent::class, static function () use (&$seen): void {
            $seen[] = 'after';
        });

        $before = $this->sendEvent(BeforeSendEmailEvent::class);
        $dispatcher->dispatch($before);
        self::assertSame(['before'], $seen);

        $dispatcher->dispatch($before->toPhase(AfterSendEmailEvent::class));
        self::assertSame(['before', 'after'], $seen);
    }

    public function testToPhaseCarriesStateOver(): void
    {
        $before = $this->sendEvent(BeforeSendEmailEvent::class);
        $after = $before->toPhase(AfterSendEmailEvent::class);

        self::assertInstanceOf(AfterSendEmailEvent::class, $after);
        self::assertNotSame($before, $after);
        self::assertSame($before->getMessage(), $after->getMessage());
        self::assertSame($before->getForm(), $after->getForm());
        self::assertSame($before->getNotification(), $after->getNotification());
        self::assertSame(['a' => 1], $after->getFieldValues());
        self::assertTrue($after->isValid);
    }

    public function testToPhaseRejectsUnrelatedClasses(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->sendEvent(BeforeSendEmailEvent::class)->toPhase(\stdClass::class);
    }

    /**
     * @template T of SendEmailEvent
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function sendEvent(string $class): SendEmailEvent
    {
        return new $class(
            $this->createStub(CraftMessageAdapter::class),
            $this->form(),
            $this->template(),
            ['a' => 1],
        );
    }

    private function form(): Form
    {
        return $this->createStub(Form::class);
    }

    private function template(): NotificationTemplate
    {
        return $this->createStub(NotificationTemplate::class);
    }
}
