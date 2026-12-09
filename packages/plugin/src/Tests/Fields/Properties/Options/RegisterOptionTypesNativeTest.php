<?php

namespace Solspace\Freeform\Tests\Fields\Properties\Options;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\RegisterElementOptionTypesEvent;
use Solspace\Freeform\Events\Forms\RegisterOptionTypesEvent;
use Solspace\Freeform\Events\Forms\RegisterPredefinedOptionTypesEvent;
use Solspace\Freeform\Fields\Properties\Options\OptionTypeProviderInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RegisterOptionTypesEvent::class)]
class RegisterOptionTypesNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(RegisterOptionTypesEvent::class, Event::class));
        $this->assertFalse(is_subclass_of(RegisterElementOptionTypesEvent::class, Event::class));
        $this->assertFalse(is_subclass_of(RegisterPredefinedOptionTypesEvent::class, Event::class));
    }

    public function testDispatcherDeliversDistinctOptionTypeEvents(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $elementSeen = false;
        $predefinedSeen = false;

        $dispatcher->listen(
            RegisterElementOptionTypesEvent::class,
            static function () use (&$elementSeen): void {
                $elementSeen = true;
            }
        );
        $dispatcher->listen(
            RegisterPredefinedOptionTypesEvent::class,
            static function () use (&$predefinedSeen): void {
                $predefinedSeen = true;
            }
        );

        $extra = $this->createMock(OptionTypeProviderInterface::class);
        $dispatcher->dispatch(new RegisterElementOptionTypesEvent([$extra]));
        $dispatcher->dispatch(new RegisterPredefinedOptionTypesEvent([]));

        $this->assertTrue($elementSeen);
        $this->assertTrue($predefinedSeen);
    }

    public function testListenerCanAddType(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $extra = $this->createMock(OptionTypeProviderInterface::class);

        $dispatcher->listen(
            RegisterElementOptionTypesEvent::class,
            static function (RegisterElementOptionTypesEvent $event) use ($extra): void {
                $event->addType($extra);
            }
        );

        $event = $dispatcher->dispatch(new RegisterElementOptionTypesEvent([]));

        $this->assertContains($extra, $event->getTypes());
    }
}
