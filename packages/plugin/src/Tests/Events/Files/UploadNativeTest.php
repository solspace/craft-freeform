<?php

namespace Solspace\Freeform\Tests\Events\Files;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Files\AfterUploadEvent;
use Solspace\Freeform\Events\Files\BeforeUploadEvent;
use Solspace\Freeform\Events\Files\UploadEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(UploadEvent::class)]
class UploadNativeTest extends TestCase
{
    public function testEventsAreNativeCancelableAndPhased(): void
    {
        foreach ([UploadEvent::class, BeforeUploadEvent::class, AfterUploadEvent::class] as $class) {
            self::assertFalse(is_subclass_of($class, Event::class));
            self::assertTrue(is_a($class, CancelableEvent::class, true));
        }

        self::assertTrue(is_subclass_of(BeforeUploadEvent::class, UploadEvent::class));
        self::assertTrue(is_subclass_of(AfterUploadEvent::class, UploadEvent::class));
    }

    public function testBeforeUploadListenersCanCancelAndOnlyPhaseListenersFire(): void
    {
        $field = $this->createStub(FileUploadField::class);
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $after = 0;
        $dispatcher->listen(BeforeUploadEvent::class, static function (BeforeUploadEvent $event) use ($field): void {
            self::assertSame($field, $event->getField());
            $event->isValid = false;
        });
        $dispatcher->listen(AfterUploadEvent::class, static function () use (&$after): void {
            ++$after;
        });

        self::assertFalse($dispatcher->dispatch(new BeforeUploadEvent($field))->isValid);
        self::assertSame(0, $after);

        self::assertTrue($dispatcher->dispatch(new AfterUploadEvent($field))->isValid);
        self::assertSame(1, $after);
        self::assertSame(['isValid', 'field'], (new AfterUploadEvent($field))->fields());
    }
}
