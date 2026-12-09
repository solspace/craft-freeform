<?php

namespace Solspace\Freeform\Tests\Bundles\Fields\Types;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\FieldsBundle;
use Solspace\Freeform\Bundles\Fields\Types\RegisterFieldTypesEvent;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(RegisterFieldTypesEvent::class)]
class RegisterFieldTypesNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(RegisterFieldTypesEvent::class, Event::class));
    }

    public function testFieldsBundleListensOnDispatcher(): void
    {
        $inner = new ArrayEventDispatcher();
        $dispatcher = new FreeformDispatcher($inner);
        new FieldsBundle($dispatcher);

        $this->assertTrue($inner->hasListeners(RegisterFieldTypesEvent::class));
    }

    public function testAddTypeRegistersBuiltInFieldWithoutPluginBoot(): void
    {
        $event = new RegisterFieldTypesEvent();
        $event->addType(TextField::class);

        $this->assertContains(TextField::class, $event->getTypes());
    }
}
