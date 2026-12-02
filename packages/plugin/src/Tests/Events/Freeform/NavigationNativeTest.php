<?php

namespace Solspace\Freeform\Tests\Events\Freeform;

use CraftCms\Cms\Cp\Data\NavItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Types\Surveys\EventListeners\RegisterSettings;
use Solspace\Freeform\Bundles\Navigation\NavigationBundle;
use Solspace\Freeform\Events\Freeform\RegisterCpSubnavItemsEvent;
use Solspace\Freeform\Events\Freeform\RegisterSettingsNavigationEvent;
use Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners\NavigationItem;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RegisterCpSubnavItemsEvent::class)]
#[CoversClass(RegisterSettingsNavigationEvent::class)]
#[CoversClass(NavigationBundle::class)]
#[CoversClass(RegisterSettings::class)]
#[CoversClass(NavigationItem::class)]
class NavigationNativeTest extends TestCase
{
    public function testEventsAreNotYiiBased(): void
    {
        self::assertFalse(is_subclass_of(RegisterCpSubnavItemsEvent::class, Event::class));
        self::assertFalse(is_subclass_of(RegisterSettingsNavigationEvent::class, Event::class));
    }

    public function testSubnavItemsCanBeInsertedAfterAnExistingHandle(): void
    {
        $event = new RegisterCpSubnavItemsEvent(new NavItem(['id' => 'freeform', 'label' => 'Freeform']), []);
        $event->addSubnavItem('forms', 'Forms', 'freeform/forms');
        $event->addSubnavItem('settings', 'Settings', 'freeform/settings');
        $event->addSubnavItem('spam', 'Spam', 'freeform/spam', 'forms', ['badgeCount' => 3]);
        $event->addToNav('badgeCount', 5);

        self::assertSame(['forms', 'spam', 'settings'], array_keys($event->getSubnavItems()));
        self::assertSame(3, $event->getSubnavItems()['spam']['badgeCount']);
        self::assertSame(5, $event->getNav()->badgeCount);
    }

    public function testNavigationBundleListensOnTheDispatcher(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new NavigationBundle($dispatcher);

        self::assertTrue($dispatcher->hasListeners(RegisterCpSubnavItemsEvent::class));
    }

    public function testSettingsNavigationItemsAndHeadersAreInsertedInOrder(): void
    {
        $event = new RegisterSettingsNavigationEvent(['general' => ['title' => 'General'], 'spam' => ['title' => 'Spam']]);
        $event->addHeader('form-types', 'Form Types', 'general');
        $event->addNavigationItem('surveys', 'Surveys', 'form-types');
        $event->addNavigationItem('last', 'Last');

        self::assertSame(['general', 'form-types', 'surveys', 'spam', 'last'], array_keys($event->getNavigation()));
        self::assertSame(['heading' => 'Form Types'], $event->getNavigation()['form-types']);
        self::assertSame(['navigation' => $event->getNavigation()], $event->toArray());
    }

    public function testFormMonitorAddsItsSettingsNavigationItemThroughTheDispatcher(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $listener = $this->getMockBuilder(NavigationItem::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['registerController'])
            ->getMock()
        ;
        $listener->__construct($dispatcher);

        self::assertTrue($dispatcher->hasListeners(RegisterSettingsNavigationEvent::class));

        $event = $dispatcher->dispatch(new RegisterSettingsNavigationEvent(['notices-and-alerts' => ['title' => 'Alerts'], 'diagnostics' => ['title' => 'Diagnostics']]));

        self::assertSame(['notices-and-alerts', 'form-monitor', 'diagnostics'], array_keys($event->getNavigation()));
    }

    public function testSurveysRegistersItsSettingsListenerOnTheDispatcher(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new RegisterSettings($dispatcher);

        self::assertTrue($dispatcher->hasListeners(RegisterSettingsNavigationEvent::class));
    }
}
