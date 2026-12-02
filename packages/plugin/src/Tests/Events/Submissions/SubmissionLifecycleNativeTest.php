<?php

namespace Solspace\Freeform\Tests\Events\Submissions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Submissions\AfterDeleteEvent;
use Solspace\Freeform\Events\Submissions\BeforeDeleteEvent;
use Solspace\Freeform\Events\Submissions\DeleteEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Events\Submissions\RenderSubmissionFieldEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(DeleteEvent::class)]
#[CoversClass(BeforeDeleteEvent::class)]
#[CoversClass(AfterDeleteEvent::class)]
#[CoversClass(RenderSubmissionFieldEvent::class)]
#[CoversClass(ProcessSubmissionEvent::class)]
class SubmissionLifecycleNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            DeleteEvent::class,
            BeforeDeleteEvent::class,
            AfterDeleteEvent::class,
            RenderSubmissionFieldEvent::class,
            ProcessSubmissionEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testDeletePhasesAndProcessAreDistinct(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);
        $seen = [];

        $dispatcher->listen(BeforeDeleteEvent::class, static function (BeforeDeleteEvent $event) use (&$seen): void {
            $seen[] = 'before-delete';
            $event->isValid = false;
        });
        $dispatcher->listen(AfterDeleteEvent::class, static function () use (&$seen): void {
            $seen[] = 'after-delete';
        });
        $dispatcher->listen(ProcessSubmissionEvent::class, static function (ProcessSubmissionEvent $event) use (&$seen): void {
            $seen[] = 'process';
            $event->isValid = false;
        });
        $dispatcher->listen(RenderSubmissionFieldEvent::class, static function () use (&$seen): void {
            $seen[] = 'render';
        });

        $this->assertTrue($inner->hasListeners(BeforeDeleteEvent::class));
        $this->assertTrue($inner->hasListeners(AfterDeleteEvent::class));
        $this->assertTrue($inner->hasListeners(ProcessSubmissionEvent::class));
        $this->assertFalse($inner->hasListeners(DeleteEvent::class));

        $form = $this->createMock(Form::class);
        // Avoid createMock(Submission) — loads SubmissionQuery under bare PHPUnit.
        $before = (new \ReflectionClass(BeforeDeleteEvent::class))->newInstanceWithoutConstructor();
        $after = (new \ReflectionClass(AfterDeleteEvent::class))->newInstanceWithoutConstructor();
        $process = (new \ReflectionClass(ProcessSubmissionEvent::class))->newInstanceWithoutConstructor();
        (new \ReflectionClass(ProcessSubmissionEvent::class))->getProperty('form')->setValue($process, $form);

        $dispatcher->dispatch($before);
        $dispatcher->dispatch($after);
        $dispatcher->dispatch($process);

        $this->assertSame(['before-delete', 'after-delete', 'process'], $seen);
        $this->assertFalse($before->isValid);
        $this->assertFalse($process->isValid);
        $this->assertTrue(is_a(BeforeDeleteEvent::class, DeleteEvent::class, true));
        $this->assertTrue(is_a(AfterDeleteEvent::class, DeleteEvent::class, true));
    }
}
