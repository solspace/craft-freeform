<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Events\ArrayableEvent;
use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RegisterIntegrationTypesEvent::class)]
class RegisterIntegrationTypesNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(RegisterIntegrationTypesEvent::class, Event::class));
        $this->assertFalse(is_subclass_of(RegisterIntegrationTypesEvent::class, ArrayableEvent::class));
    }

    public function testDispatchWithoutListenersYieldsNoTypes(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());

        $event = $dispatcher->dispatch(new RegisterIntegrationTypesEvent($this->createStub(IntegrationTypeProvider::class)));

        $this->assertInstanceOf(RegisterIntegrationTypesEvent::class, $event);
        $this->assertSame([], $event->getTypes());
    }

    public function testListenersRegisterTypesThroughDispatcher(): void
    {
        $typeA = new Type(name: 'A', type: Type::TYPE_CRM);
        $typeB = new Type(name: 'B', type: Type::TYPE_WEBHOOKS);

        $provider = $this->createMock(IntegrationTypeProvider::class);
        $provider
            ->expects($this->exactly(3))
            ->method('getTypeDefinition')
            ->willReturnCallback(static fn (string $class): ?Type => match ($class) {
                'ClassA' => $typeA,
                'ClassB' => $typeB,
                default => null,
            })
        ;

        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(
            RegisterIntegrationTypesEvent::class,
            static fn (RegisterIntegrationTypesEvent $event) => $event->addType('ClassA')->addType('ClassA')->addType('Unknown'),
        );
        $dispatcher->listen(
            RegisterIntegrationTypesEvent::class,
            static fn (RegisterIntegrationTypesEvent $event) => $event->addType('ClassB'),
        );

        $event = $dispatcher->dispatch(new RegisterIntegrationTypesEvent($provider));

        $this->assertSame(['ClassA' => $typeA, 'ClassB' => $typeB], $event->getTypes());
    }
}
