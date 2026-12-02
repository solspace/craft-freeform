<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\PhoneField\PhoneFieldBundle;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Integrations\Captchas\Turnstile\TurnstileBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(CollectScriptsEvent::class)]
class CollectScriptsNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(CollectScriptsEvent::class, Event::class));
    }

    public function testBundlesListenOnDispatcher(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);

        new PhoneFieldBundle($dispatcher);
        new TurnstileBundle($dispatcher);

        $this->assertTrue($inner->hasListeners(CollectScriptsEvent::class));
    }

    public function testListenersCanContributeWithoutAssetManager(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = [];

        $dispatcher->listen(
            CollectScriptsEvent::class,
            static function (CollectScriptsEvent $event) use (&$seen): void {
                $seen[] = 'listener';
                // Empty manifest means addScript is a no-op; just prove delivery.
            }
        );

        $dispatcher->dispatch(new CollectScriptsEvent(['freeform']));

        $this->assertSame(['listener'], $seen);
    }
}
