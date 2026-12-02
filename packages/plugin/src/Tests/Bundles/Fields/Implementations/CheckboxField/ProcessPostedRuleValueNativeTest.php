<?php

namespace Solspace\Freeform\Tests\Bundles\Fields\Implementations\CheckboxField;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\CheckboxField\CheckboxFieldBundle;
use Solspace\Freeform\Events\Rules\ProcessPostedRuleValueEvent;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;

#[CoversClass(CheckboxFieldBundle::class)]
class ProcessPostedRuleValueNativeTest extends TestCase
{
    public function testCheckboxListenerRunsThroughFreeformDispatcher(): void
    {
        $bundle = (new \ReflectionClass(CheckboxFieldBundle::class))->newInstanceWithoutConstructor();
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(ProcessPostedRuleValueEvent::class, [$bundle, 'processPostedRuleValue']);

        $field = $this->createMock(CheckboxField::class);
        $field->method('getValue')->willReturn('');
        $field->method('isChecked')->willReturn(true);

        $event = $dispatcher->dispatch(new ProcessPostedRuleValueEvent($field));

        $this->assertSame('1', $event->getValue());
    }
}
