<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Events\Forms\AfterValidateEvent;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(HandleRequestEvent::class)]
class SubmitPipelineNativeTest extends TestCase
{
    public function testCancelableEventsAreNotYiiBased(): void
    {
        foreach ([
            CancelableEvent::class,
            HandleRequestEvent::class,
            BeforeHandleRequestEvent::class,
            AfterHandleRequestEvent::class,
            ValidationEvent::class,
            BeforeValidateEvent::class,
            AfterValidateEvent::class,
            SubmitEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testHandleRequestPhasesAreDistinct(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $before = false;
        $after = false;
        $dispatcher->listen(BeforeHandleRequestEvent::class, static function () use (&$before): void {
            $before = true;
        });
        $dispatcher->listen(AfterHandleRequestEvent::class, static function () use (&$after): void {
            $after = true;
        });

        $form = $this->createMock(Form::class);
        $request = Request::create('/');

        $dispatcher->dispatch(new BeforeHandleRequestEvent($form, $request));
        $dispatcher->dispatch(new AfterHandleRequestEvent($form, $request));

        $this->assertTrue($before);
        $this->assertTrue($after);
    }

    public function testValidationCanBeCanceled(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(
            BeforeValidateEvent::class,
            static function (BeforeValidateEvent $event): void {
                $event->setValidationOverride(true);
            }
        );

        $form = $this->createMock(Form::class);
        $event = $dispatcher->dispatch(new BeforeValidateEvent($form));

        $this->assertFalse($event->isValid);
        $this->assertTrue($event->getValidationOverride());
    }

    public function testSubmitEventCanBeCanceled(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(
            SubmitEvent::class,
            static function (SubmitEvent $event): void {
                $event->isValid = false;
            }
        );

        $form = $this->createMock(Form::class);
        $event = $dispatcher->dispatch(new SubmitEvent($form));

        $this->assertFalse($event->isValid);
    }
}
