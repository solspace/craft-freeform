<?php

namespace Solspace\Freeform\Tests\Events\Submissions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\LoadFormEvent;
use Solspace\Freeform\Events\Submissions\ProcessFieldValueEvent;
use Solspace\Freeform\Events\Submissions\RenderTableValueEvent;
use Solspace\Freeform\Events\Submissions\SetSubmissionFieldValueEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RenderTableValueEvent::class)]
#[CoversClass(ProcessFieldValueEvent::class)]
#[CoversClass(SetSubmissionFieldValueEvent::class)]
#[CoversClass(LoadFormEvent::class)]
class SubmissionFieldNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            RenderTableValueEvent::class,
            ProcessFieldValueEvent::class,
            SetSubmissionFieldValueEvent::class,
            LoadFormEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testDispatcherRegistersDistinctListeners(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);

        $dispatcher->listen(RenderTableValueEvent::class, static fn () => null);
        $dispatcher->listen(ProcessFieldValueEvent::class, static function (ProcessFieldValueEvent $event): void {
            $event->isValid = false;
        });
        $dispatcher->listen(SetSubmissionFieldValueEvent::class, static fn () => null);
        $dispatcher->listen(LoadFormEvent::class, static fn () => null);

        $this->assertTrue($inner->hasListeners(RenderTableValueEvent::class));
        $this->assertTrue($inner->hasListeners(ProcessFieldValueEvent::class));
        $this->assertTrue($inner->hasListeners(SetSubmissionFieldValueEvent::class));
        $this->assertTrue($inner->hasListeners(LoadFormEvent::class));
    }
}
