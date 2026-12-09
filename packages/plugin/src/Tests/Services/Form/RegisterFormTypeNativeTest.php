<?php

namespace Solspace\Freeform\Tests\Services\Form;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Attributes\Form\Type;
use Solspace\Freeform\Events\Forms\Types\RegisterFormTypeEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\FormTypes\FormTypeInterface;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RegisterFormTypeEvent::class)]
class RegisterFormTypeNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(RegisterFormTypeEvent::class, Event::class));
    }

    public function testDispatcherMergesListenerTypes(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(
            RegisterFormTypeEvent::class,
            static function (RegisterFormTypeEvent $event): void {
                $event->addType(RegisterFormTypeStub::class);
            }
        );

        $event = $dispatcher->dispatch(new RegisterFormTypeEvent());
        $classes = array_map(static fn ($type) => $type->class, $event->getTypes());

        $this->assertContains(RegisterFormTypeStub::class, $classes);
    }

    public function testAddTypeAcceptsFormTypeInterface(): void
    {
        $event = new RegisterFormTypeEvent();
        $event->addType(RegisterFormTypeStub::class);

        $this->assertCount(1, $event->getTypes());
        $this->assertSame(RegisterFormTypeStub::class, $event->getTypes()[0]->class);
    }
}

#[Type('Stub')]
final class RegisterFormTypeStub implements FormTypeInterface {}
