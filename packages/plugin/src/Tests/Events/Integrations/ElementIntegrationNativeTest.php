<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\Elements\ValueTransformers\ArrayValueTransformer;
use Solspace\Freeform\Bundles\Integrations\Elements\ValueTransformers\BooleanValueTransformer;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\AfterConnectEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\AfterValidateEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\BeforeConnectEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\BeforeValidateEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ConnectEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ValidateEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Elements\User\EventListeners\PasswordTransform;
use Solspace\Freeform\Integrations\Elements\User\User;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Integrations\Types\Elements\ElementIntegrationInterface;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(ProcessValueEvent::class)]
#[CoversClass(ValidateEvent::class)]
#[CoversClass(ConnectEvent::class)]
#[CoversClass(BeforeValidateEvent::class)]
#[CoversClass(AfterValidateEvent::class)]
#[CoversClass(BeforeConnectEvent::class)]
#[CoversClass(AfterConnectEvent::class)]
#[CoversClass(ArrayValueTransformer::class)]
#[CoversClass(BooleanValueTransformer::class)]
#[CoversClass(PasswordTransform::class)]
class ElementIntegrationNativeTest extends TestCase
{
    private FreeformDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
    }

    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            ProcessValueEvent::class,
            ValidateEvent::class,
            ConnectEvent::class,
            BeforeValidateEvent::class,
            AfterValidateEvent::class,
            BeforeConnectEvent::class,
            AfterConnectEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class.' must not extend Yii Event');
            $this->assertTrue(is_subclass_of($class, CancelableEvent::class), $class.' must be a Freeform cancelable event');
        }
    }

    public function testPhaseSubclassesExtendTheirBaseEvent(): void
    {
        $this->assertTrue(is_subclass_of(BeforeValidateEvent::class, ValidateEvent::class));
        $this->assertTrue(is_subclass_of(AfterValidateEvent::class, ValidateEvent::class));
        $this->assertTrue(is_subclass_of(BeforeConnectEvent::class, ConnectEvent::class));
        $this->assertTrue(is_subclass_of(AfterConnectEvent::class, ConnectEvent::class));
        $this->assertTrue(is_subclass_of(ValidateEvent::class, FormEventInterface::class));
        $this->assertTrue(is_subclass_of(ConnectEvent::class, FormEventInterface::class));
    }

    public function testElementProcessValueEventIsSeparateFromCrm(): void
    {
        $this->assertNotSame(
            \Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent::class,
            ProcessValueEvent::class,
        );
        $this->assertFalse(is_subclass_of(ProcessValueEvent::class, \Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent::class));
    }

    public function testLegacyEventConstantsAreDeprecated(): void
    {
        foreach (['EVENT_PROCESS_VALUE', 'EVENT_BEFORE_VALIDATE', 'EVENT_AFTER_VALIDATE', 'EVENT_BEFORE_CONNECT', 'EVENT_AFTER_CONNECT'] as $name) {
            $doc = (new \ReflectionClassConstant(ElementIntegrationInterface::class, $name))->getDocComment();
            $this->assertIsString($doc, $name);
            $this->assertStringContainsString('@deprecated', $doc, $name);
        }
    }

    public function testValidatePhasesReachOnlyTheirOwnListeners(): void
    {
        $order = [];
        $this->dispatcher->listen(
            BeforeValidateEvent::class,
            static function (BeforeValidateEvent $event) use (&$order): void {
                $order[] = 'before';
                $event->isValid = false;
            }
        );
        $this->dispatcher->listen(
            AfterValidateEvent::class,
            static function (AfterValidateEvent $event) use (&$order): void {
                $order[] = 'after';
            }
        );

        $before = $this->dispatcher->dispatch(new BeforeValidateEvent(...$this->eventArgs()));
        $this->assertSame(['before'], $order);
        $this->assertFalse($before->isValid);

        $after = $this->dispatcher->dispatch(new AfterValidateEvent(...$this->eventArgs()));
        $this->assertSame(['before', 'after'], $order);
        $this->assertTrue($after->isValid);
    }

    public function testConnectPhasesReachOnlyTheirOwnListeners(): void
    {
        $order = [];
        $this->dispatcher->listen(
            BeforeConnectEvent::class,
            static function (BeforeConnectEvent $event) use (&$order): void {
                $order[] = 'before';
                $event->isValid = false;
            }
        );
        $this->dispatcher->listen(
            AfterConnectEvent::class,
            static function (AfterConnectEvent $event) use (&$order): void {
                $order[] = 'after';
            }
        );

        $before = $this->dispatcher->dispatch(new BeforeConnectEvent(...$this->eventArgs()));
        $this->assertFalse($before->isValid);

        $after = $this->dispatcher->dispatch(new AfterConnectEvent(...$this->eventArgs()));
        $this->assertTrue($after->isValid);
        $this->assertSame(['before', 'after'], $order);
    }

    public function testPhaseEventsExposeFormIntegrationAndElement(): void
    {
        [$form, $integration, $element] = $this->eventArgs();

        foreach ([BeforeValidateEvent::class, AfterValidateEvent::class, BeforeConnectEvent::class, AfterConnectEvent::class] as $class) {
            $event = new $class($form, $integration, $element);

            $this->assertSame($form, $event->getForm());
            $this->assertSame($integration, $event->getIntegration());
            $this->assertSame($element, $event->getElement());
        }
    }

    public function testTransformersMutateValueThroughDispatcher(): void
    {
        new BooleanValueTransformer($this->dispatcher);
        new ArrayValueTransformer($this->dispatcher);

        $event = $this->dispatcher->dispatch($this->processValueEvent('enabled', 'no'));

        $this->assertFalse($event->getValue());
        $this->assertTrue($event->isValid);
    }

    public function testUserListenersFilterByIntegration(): void
    {
        new PasswordTransform($this->dispatcher);

        $other = $this->createStub(ElementIntegrationInterface::class);
        $event = $this->dispatcher->dispatch($this->processValueEvent('newPassword', '', $other));
        $this->assertSame('', $event->getValue());

        $user = $this->createStub(User::class);
        $event = $this->dispatcher->dispatch($this->processValueEvent('newPassword', '', $user));
        $this->assertNull($event->getValue());
    }

    private function processValueEvent(string $handle, mixed $value, ?IntegrationInterface $integration = null): ProcessValueEvent
    {
        return new ProcessValueEvent(
            $integration ?? $this->createStub(ElementIntegrationInterface::class),
            $this->createStub(Form::class),
            null,
            null,
            $handle,
            $value,
        );
    }

    /**
     * @return array{Form, ElementIntegrationInterface, ElementInterface}
     */
    private function eventArgs(): array
    {
        return [
            $this->createStub(Form::class),
            $this->createStub(ElementIntegrationInterface::class),
            $this->createStub(ElementInterface::class),
        ];
    }
}
