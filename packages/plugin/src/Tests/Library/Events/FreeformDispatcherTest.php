<?php

namespace Solspace\Freeform\Tests\Library\Events;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Rules\ProcessPostedRuleValueEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;

#[CoversClass(FreeformDispatcher::class)]
class FreeformDispatcherTest extends TestCase
{
    public function testDispatchInvokesListenersAndReturnsEvent(): void
    {
        $field = $this->createMock(FieldInterface::class);
        $field->method('getValue')->willReturn('raw');

        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(
            ProcessPostedRuleValueEvent::class,
            static function (ProcessPostedRuleValueEvent $event): void {
                $event->setValue('normalized');
            }
        );

        $event = $dispatcher->dispatch(new ProcessPostedRuleValueEvent($field));

        $this->assertSame('normalized', $event->getValue());
        $this->assertSame($field, $event->getField());
    }
}
