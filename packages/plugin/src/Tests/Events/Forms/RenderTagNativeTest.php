<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\HiddenInputs\ActionInput;
use Solspace\Freeform\Events\Forms\RenderAfterClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderCaptchasEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RenderTagEvent::class)]
class RenderTagNativeTest extends TestCase
{
    public function testEventHierarchyIsNotYiiBased(): void
    {
        foreach ([
            RenderTagEvent::class,
            RenderBeforeOpenTagEvent::class,
            RenderAfterOpenTagEvent::class,
            RenderBeforeClosingTagEvent::class,
            RenderAfterClosingTagEvent::class,
            RenderCaptchasEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testPhaseEventsAreDistinctOnDispatcher(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);

        $beforeOpen = false;
        $afterOpen = false;
        $dispatcher->listen(RenderBeforeOpenTagEvent::class, static function () use (&$beforeOpen): void {
            $beforeOpen = true;
        });
        $dispatcher->listen(RenderAfterOpenTagEvent::class, static function () use (&$afterOpen): void {
            $afterOpen = true;
        });

        $form = $this->createMock(Form::class);
        $dispatcher->dispatch(new RenderBeforeOpenTagEvent($form));
        $dispatcher->dispatch(new RenderAfterOpenTagEvent($form));

        $this->assertTrue($beforeOpen);
        $this->assertTrue($afterOpen);
    }

    public function testOnceFiresOnlyOnce(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $count = 0;
        $dispatcher->once(RenderAfterOpenTagEvent::class, static function () use (&$count): void {
            ++$count;
        });

        $form = $this->createMock(Form::class);
        $dispatcher->dispatch(new RenderAfterOpenTagEvent($form));
        $dispatcher->dispatch(new RenderAfterOpenTagEvent($form));

        $this->assertSame(1, $count);
    }

    public function testActionInputListensForAfterOpen(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);
        new ActionInput($dispatcher);

        $this->assertTrue($inner->hasListeners(RenderAfterOpenTagEvent::class));
    }
}
