<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\DisableFunctionalityEvent;
use Solspace\Freeform\Events\Forms\FormLoadedEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\PersistStateEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\SetPropertiesEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(AttachFormAttributesEvent::class)]
#[CoversClass(OutputAsJsonEvent::class)]
#[CoversClass(SetPropertiesEvent::class)]
#[CoversClass(FormLoadedEvent::class)]
#[CoversClass(RegisterContextEvent::class)]
#[CoversClass(PersistStateEvent::class)]
#[CoversClass(DisableFunctionalityEvent::class)]
class FormLifecycleNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        foreach ([
            AttachFormAttributesEvent::class,
            OutputAsJsonEvent::class,
            SetPropertiesEvent::class,
            FormLoadedEvent::class,
            RegisterContextEvent::class,
            PersistStateEvent::class,
            DisableFunctionalityEvent::class,
        ] as $class) {
            $this->assertFalse(is_subclass_of($class, Event::class), $class);
        }
    }

    public function testDispatcherDeliversEachEventIndependently(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];

        $dispatcher->listen(AttachFormAttributesEvent::class, static function () use (&$seen): void {
            $seen[] = 'attach';
        });
        $dispatcher->listen(OutputAsJsonEvent::class, static function (OutputAsJsonEvent $event) use (&$seen): void {
            $event->add('ok', true);
            $seen[] = 'json';
        });
        $dispatcher->listen(SetPropertiesEvent::class, static function (SetPropertiesEvent $event) use (&$seen): void {
            $event->setProperties(['x' => 1]);
            $seen[] = 'props';
        });
        $dispatcher->listen(FormLoadedEvent::class, static function () use (&$seen): void {
            $seen[] = 'loaded';
        });
        $dispatcher->listen(RegisterContextEvent::class, static function () use (&$seen): void {
            $seen[] = 'context';
        });
        $dispatcher->listen(PersistStateEvent::class, static function () use (&$seen): void {
            $seen[] = 'persist';
        });
        $dispatcher->listen(DisableFunctionalityEvent::class, static function (DisableFunctionalityEvent $event) use (&$seen): void {
            $event->setSettings(['api' => true]);
            $seen[] = 'disable';
        });

        $form = $this->createMock(Form::class);

        $json = $dispatcher->dispatch(new OutputAsJsonEvent($form, []));
        $props = $dispatcher->dispatch(new SetPropertiesEvent($form, []));
        $disable = $dispatcher->dispatch(new DisableFunctionalityEvent($form, null));
        $dispatcher->dispatch(new AttachFormAttributesEvent($form));
        $dispatcher->dispatch(new FormLoadedEvent($form));
        $dispatcher->dispatch(new RegisterContextEvent($form));
        $dispatcher->dispatch(new PersistStateEvent($form));

        $this->assertSame(['json', 'props', 'disable', 'attach', 'loaded', 'context', 'persist'], $seen);
        $this->assertTrue($json->getJsonObject()['ok']);
        $this->assertSame(['x' => 1], $props->getProperties());
        $this->assertSame(['api' => true], $disable->getSettings());
    }
}
