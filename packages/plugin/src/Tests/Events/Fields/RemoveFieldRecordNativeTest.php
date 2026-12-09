<?php

namespace Solspace\Freeform\Tests\Events\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\GroupField\GroupFieldBundle;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Fields\RemoveFieldRecordEvent;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;
use yii\db\BaseActiveRecord;

#[CoversClass(RemoveFieldRecordEvent::class)]
#[CoversClass(GroupFieldBundle::class)]
class RemoveFieldRecordNativeTest extends TestCase
{
    public function testEventIsNativeAndCancelable(): void
    {
        self::assertFalse(is_subclass_of(RemoveFieldRecordEvent::class, Event::class));
        self::assertTrue(is_subclass_of(RemoveFieldRecordEvent::class, CancelableEvent::class));
        self::assertTrue((new RemoveFieldRecordEvent($this->record(TextField::class)))->isValid);
    }

    public function testListenersReceiveTheRecordAndCanCancelTheRemoval(): void
    {
        $record = $this->record(TextField::class);
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(RemoveFieldRecordEvent::class, static function (RemoveFieldRecordEvent $event) use ($record): void {
            self::assertSame($record, $event->getRecord());
            $event->isValid = false;
        });

        $event = $dispatcher->dispatch(new RemoveFieldRecordEvent($record));

        self::assertFalse($event->isValid);
    }

    public function testGroupFieldBundleListensOnTheDispatcherAndIgnoresNonGroupFields(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new GroupFieldBundle($dispatcher);

        self::assertTrue($dispatcher->hasListeners(RemoveFieldRecordEvent::class));

        $event = $dispatcher->dispatch(new RemoveFieldRecordEvent($this->record(TextField::class)));

        self::assertTrue($event->isValid, 'Regular fields keep the default deletion.');
    }

    private function record(string $type): FormFieldRecord
    {
        $record = $this->getMockBuilder(FormFieldRecord::class)->disableOriginalConstructor()->getMock();

        // Active records resolve attributes through the database schema; seed the attribute bag directly.
        $attributes = new \ReflectionProperty(BaseActiveRecord::class, '_attributes');
        $attributes->setValue($record, ['type' => $type]);

        return $record;
    }
}
