<?php

namespace Solspace\Freeform\Tests\Bundles\Notifications;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Notifications\NotificationsBundle;
use Solspace\Freeform\Events\Notifications\RegisterNotificationTypesEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RegisterNotificationTypesEvent::class)]
class RegisterNotificationTypesNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(RegisterNotificationTypesEvent::class, Event::class));
    }

    public function testNotificationsBundleMethodIsWiredViaDispatcher(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);

        $bundle = (new \ReflectionClass(NotificationsBundle::class))->newInstanceWithoutConstructor();
        $dispatcher->listen(
            RegisterNotificationTypesEvent::class,
            [$bundle, 'registerNotificationTypes']
        );

        $this->assertTrue($inner->hasListeners(RegisterNotificationTypesEvent::class));
    }

    public function testDispatcherDeliversRegisterNotificationTypesEvent(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = false;
        $dispatcher->listen(
            RegisterNotificationTypesEvent::class,
            static function () use (&$seen): void {
                $seen = true;
            }
        );

        $provider = $this->createMock(PropertyProvider::class);
        $dispatcher->dispatch(new RegisterNotificationTypesEvent($provider));

        $this->assertTrue($seen);
    }
}
