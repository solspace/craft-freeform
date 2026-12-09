<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\AfterResetEvent;
use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\CreateSubmissionEvent;
use Solspace\Freeform\Events\Forms\DuplicateCheckEvent;
use Solspace\Freeform\Events\Forms\GetCustomPropertyEvent;
use Solspace\Freeform\Events\Forms\QuickLoadEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Events\Forms\SetFieldValuesEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(QuickLoadEvent::class)]
#[CoversClass(BeforeResetEvent::class)]
#[CoversClass(AfterResetEvent::class)]
#[CoversClass(GetCustomPropertyEvent::class)]
#[CoversClass(DuplicateCheckEvent::class)]
#[CoversClass(SetFieldValuesEvent::class)]
#[CoversClass(CreateSubmissionEvent::class)]
class FormStateNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            QuickLoadEvent::class,
            ResetEvent::class,
            BeforeResetEvent::class,
            AfterResetEvent::class,
            GetCustomPropertyEvent::class,
            DuplicateCheckEvent::class,
            SetFieldValuesEvent::class,
            CreateSubmissionEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testDispatcherDeliversLifecycleEventsIndependently(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];

        $dispatcher->listen(QuickLoadEvent::class, static function () use (&$seen): void {
            $seen[] = 'quick';
        });
        $dispatcher->listen(BeforeResetEvent::class, static function (BeforeResetEvent $event) use (&$seen): void {
            $seen[] = 'before-reset';
            $event->isValid = false;
        });
        $dispatcher->listen(AfterResetEvent::class, static function () use (&$seen): void {
            $seen[] = 'after-reset';
        });
        $dispatcher->listen(GetCustomPropertyEvent::class, static function (GetCustomPropertyEvent $event) use (&$seen): void {
            $event->setValue('payload');
            $seen[] = 'prop';
        });
        $dispatcher->listen(DuplicateCheckEvent::class, static function () use (&$seen): void {
            $seen[] = 'dup';
        });
        $dispatcher->listen(SetFieldValuesEvent::class, static function (SetFieldValuesEvent $event) use (&$seen): void {
            $event->setValue('email', 'a@b.c');
            $seen[] = 'values';
        });

        $form = $this->createMock(Form::class);

        $before = $dispatcher->dispatch(new BeforeResetEvent($form));
        $dispatcher->dispatch(new AfterResetEvent($form));
        $prop = $dispatcher->dispatch(new GetCustomPropertyEvent($form, 'payload'));
        $values = $dispatcher->dispatch(new SetFieldValuesEvent($form, []));
        $dispatcher->dispatch(new QuickLoadEvent($form, []));
        $dispatcher->dispatch(new DuplicateCheckEvent($form));

        $this->assertSame(['before-reset', 'after-reset', 'prop', 'values', 'quick', 'dup'], $seen);
        $this->assertFalse($before->isValid);
        $this->assertTrue($prop->getIsSet());
        $this->assertSame('payload', $prop->getValue());
        $this->assertSame(['email' => 'a@b.c'], $values->getValues());
        $this->assertTrue(is_a(BeforeResetEvent::class, ResetEvent::class, true));
        $this->assertTrue(is_a(AfterResetEvent::class, ResetEvent::class, true));
    }
}
