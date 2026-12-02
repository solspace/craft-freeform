<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\AfterAsyncSpamValidationEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\StoreSubmissionEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(AfterSubmitEvent::class)]
class AfterSubmitNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            AfterSubmitEvent::class,
            AfterSubmitAttemptEvent::class,
            AfterAsyncSpamValidationEvent::class,
            StoreSubmissionEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testAfterSubmitPhasesAreDistinct(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];
        $dispatcher->listen(AfterSubmitEvent::class, static function () use (&$seen): void {
            $seen[] = 'after';
        });
        $dispatcher->listen(AfterSubmitAttemptEvent::class, static function () use (&$seen): void {
            $seen[] = 'attempt';
        });
        $dispatcher->listen(AfterAsyncSpamValidationEvent::class, static function () use (&$seen): void {
            $seen[] = 'async';
        });

        $form = $this->createMock(Form::class);
        $dispatcher->dispatch(new AfterSubmitEvent($form));
        $dispatcher->dispatch(new AfterSubmitAttemptEvent($form));
        $dispatcher->dispatch(new AfterAsyncSpamValidationEvent($form));

        $this->assertSame(['after', 'attempt', 'async'], $seen);
        $this->assertInstanceOf(SubmitEvent::class, new AfterSubmitEvent($form));
    }
}
