<?php

namespace Solspace\Freeform\Tests\Events\Submissions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Submissions\AfterSubmitEvent;
use Solspace\Freeform\Events\Submissions\BeforeSubmitEvent;
use Solspace\Freeform\Events\Submissions\SubmitEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(SubmitEvent::class)]
#[CoversClass(BeforeSubmitEvent::class)]
#[CoversClass(AfterSubmitEvent::class)]
class SubmissionSubmitNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            SubmitEvent::class,
            BeforeSubmitEvent::class,
            AfterSubmitEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testBeforeAndAfterPhasesAreDistinctAndCancelable(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);
        $seen = [];

        $dispatcher->listen(BeforeSubmitEvent::class, static function (BeforeSubmitEvent $event) use (&$seen): void {
            $seen[] = 'before';
            $event->isValid = false;
        });
        $dispatcher->listen(AfterSubmitEvent::class, static function () use (&$seen): void {
            $seen[] = 'after';
        });

        $this->assertTrue($inner->hasListeners(BeforeSubmitEvent::class));
        $this->assertTrue($inner->hasListeners(AfterSubmitEvent::class));
        $this->assertFalse($inner->hasListeners(SubmitEvent::class));

        $form = $this->createMock(Form::class);
        // Avoid createMock(Submission) — loads SubmissionQuery under bare PHPUnit.
        $before = (new \ReflectionClass(BeforeSubmitEvent::class))->newInstanceWithoutConstructor();
        $after = (new \ReflectionClass(AfterSubmitEvent::class))->newInstanceWithoutConstructor();
        $ref = new \ReflectionClass(SubmitEvent::class);
        $ref->getProperty('form')->setValue($before, $form);
        $ref->getProperty('form')->setValue($after, $form);

        $dispatcher->dispatch($before);
        $dispatcher->dispatch($after);

        $this->assertSame(['before', 'after'], $seen);
        $this->assertFalse($before->isValid);
        $this->assertTrue(is_a(BeforeSubmitEvent::class, SubmitEvent::class, true));
        $this->assertTrue(is_a(AfterSubmitEvent::class, SubmitEvent::class, true));
    }
}
