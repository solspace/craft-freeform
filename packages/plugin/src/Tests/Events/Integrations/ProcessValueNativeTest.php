<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\IntegrationsBundle;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Integrations\AfterProcessMappingEvent;
use Solspace\Freeform\Events\Integrations\BeforeProcessMappingEvent;
use Solspace\Freeform\Events\Integrations\BuildMappingContextEvent;
use Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent;
use Solspace\Freeform\Events\Integrations\ProcessMappingEvent;
use Solspace\Freeform\Events\Integrations\PushEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Integrations\OwnsValueProcessingInterface;
use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegrationInterface;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(ProcessValueEvent::class)]
#[CoversClass(ProcessMappingEvent::class)]
#[CoversClass(BeforeProcessMappingEvent::class)]
#[CoversClass(AfterProcessMappingEvent::class)]
#[CoversClass(BuildMappingContextEvent::class)]
#[CoversClass(PushEvent::class)]
#[CoversClass(IntegrationsBundle::class)]
class ProcessValueNativeTest extends TestCase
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
            ProcessMappingEvent::class,
            BeforeProcessMappingEvent::class,
            AfterProcessMappingEvent::class,
            BuildMappingContextEvent::class,
            PushEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class.' must not extend Yii Event');
        }
    }

    public function testCancelableEventsUseTheFreeformBase(): void
    {
        foreach ([ProcessValueEvent::class, ProcessMappingEvent::class, PushEvent::class] as $class) {
            $this->assertTrue(is_subclass_of($class, CancelableEvent::class), $class);
        }

        $this->assertTrue(is_subclass_of(BeforeProcessMappingEvent::class, ProcessMappingEvent::class));
        $this->assertTrue(is_subclass_of(AfterProcessMappingEvent::class, ProcessMappingEvent::class));
    }

    public function testListenerMutatesValueAndHandledFlag(): void
    {
        $event = $this->processValueEvent('raw');
        $this->assertFalse($event->handled);
        $this->assertTrue($event->isValid);

        $this->dispatcher->listen(
            ProcessValueEvent::class,
            static function (ProcessValueEvent $event): void {
                $event->setValue('converted');
                $event->handled = true;
            }
        );

        $dispatched = $this->dispatcher->dispatch($event);

        $this->assertSame($event, $dispatched);
        $this->assertSame('converted', $dispatched->getValue());
        $this->assertTrue($dispatched->handled);
    }

    public function testListenerCanCancelValue(): void
    {
        $this->dispatcher->listen(
            ProcessValueEvent::class,
            static function (ProcessValueEvent $event): void {
                $event->isValid = false;
            }
        );

        $event = $this->dispatcher->dispatch($this->processValueEvent('raw'));

        $this->assertFalse($event->isValid);
    }

    public function testListenersCheckIntegrationInstance(): void
    {
        $other = $this->createStub(IntegrationInterface::class);
        $crm = $this->createStub(CRMIntegrationInterface::class);

        $this->dispatcher->listen(
            ProcessValueEvent::class,
            static function (ProcessValueEvent $event): void {
                if (!$event->getIntegration() instanceof CRMIntegrationInterface) {
                    return;
                }

                $event->setValue('crm');
            }
        );

        $this->assertSame('raw', $this->dispatcher->dispatch($this->processValueEvent('raw', $other))->getValue());
        $this->assertSame('crm', $this->dispatcher->dispatch($this->processValueEvent('raw', $crm))->getValue());
    }

    public function testGenericProcessorSkipsHandledEvents(): void
    {
        $generic = (new \ReflectionClass(IntegrationsBundle::class))->newInstanceWithoutConstructor();
        $this->dispatcher->listen(ProcessValueEvent::class, [$generic, 'processValue']);

        $event = $this->processValueEvent(' text ');
        $this->assertSame('text', $this->dispatcher->dispatch($event)->getValue());

        $handled = $this->processValueEvent(' text ');
        $handled->handled = true;
        $this->assertSame(' text ', $this->dispatcher->dispatch($handled)->getValue());
    }

    public function testGenericProcessorSkipsIntegrationsOwningValueProcessing(): void
    {
        $generic = (new \ReflectionClass(IntegrationsBundle::class))->newInstanceWithoutConstructor();
        $this->dispatcher->listen(ProcessValueEvent::class, [$generic, 'processValue']);

        $integration = $this->createStub(OwnsValueProcessingIntegration::class);
        $event = $this->dispatcher->dispatch($this->processValueEvent(' text ', $integration));

        $this->assertSame(' text ', $event->getValue());
    }

    public function testMappingPhasesAreDispatchedToTheirOwnListeners(): void
    {
        $order = [];
        $integration = $this->createStub(IntegrationInterface::class);
        $form = $this->createStub(Form::class);

        $this->dispatcher->listen(
            BeforeProcessMappingEvent::class,
            static function (BeforeProcessMappingEvent $event) use (&$order): void {
                $order[] = 'before';
                $event->setMappedValues(['seed' => 1]);
            }
        );
        $this->dispatcher->listen(
            AfterProcessMappingEvent::class,
            static function (AfterProcessMappingEvent $event) use (&$order): void {
                $order[] = 'after';
                $event->setMappedValues([]);
                $event->isValid = false;
            }
        );

        $before = $this->dispatcher->dispatch(new BeforeProcessMappingEvent($integration, $form, ['a' => 1]));
        $after = $this->dispatcher->dispatch(new AfterProcessMappingEvent($integration, $form, ['a' => 1], ['b' => 2]));

        $this->assertSame(['before', 'after'], $order);
        $this->assertSame(['seed' => 1], $before->getMappedValues());
        $this->assertSame([], $after->getMappedValues());
        $this->assertFalse($after->isValid);
    }

    public function testBuildMappingContextIsMutableThroughDispatcher(): void
    {
        $integration = $this->createStub(IntegrationInterface::class);
        $form = $this->createStub(Form::class);

        $this->dispatcher->listen(
            BuildMappingContextEvent::class,
            static function (BuildMappingContextEvent $event): void {
                $event->addContext('custom', 'value');
            }
        );

        $event = $this->dispatcher->dispatch(new BuildMappingContextEvent($form, $integration, ['category' => 'lead']));

        $this->assertSame('value', $event->getContext()['custom']);
        $this->assertSame('lead', $event->getContext()['category']);
        $this->assertSame($form, $event->getContext()['form']);
        $this->assertSame($integration, $event->getContext()['integration']);
    }

    public function testPushEventValuesAreMutableAndCancelable(): void
    {
        $integration = $this->createStub(CRMIntegrationInterface::class);

        $this->dispatcher->listen(
            PushEvent::class,
            static function (PushEvent $event): void {
                $event->addValue('extra', 'yes');
                $event->isValid = false;
            }
        );

        $event = $this->dispatcher->dispatch(new PushEvent($integration, 'Lead', ['name' => 'Jane']));

        $this->assertSame(['name' => 'Jane', 'extra' => 'yes'], $event->getValues());
        $this->assertSame('Lead', $event->getCategory());
        $this->assertFalse($event->isValid);
    }

    private function processValueEvent(mixed $value, ?IntegrationInterface $integration = null): ProcessValueEvent
    {
        return new ProcessValueEvent(
            $integration ?? $this->createStub(IntegrationInterface::class),
            $this->createStub(Form::class),
            new FieldObject('field', 'Field', FieldObject::TYPE_STRING, 'lead'),
            null,
            $value,
        );
    }
}

interface OwnsValueProcessingIntegration extends IntegrationInterface, OwnsValueProcessingInterface {}
