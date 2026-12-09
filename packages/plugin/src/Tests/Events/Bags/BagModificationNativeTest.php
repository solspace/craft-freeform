<?php

namespace Solspace\Freeform\Tests\Events\Bags;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Bags\BagGetEvent;
use Solspace\Freeform\Events\Bags\BagModificationEvent;
use Solspace\Freeform\Events\Bags\BagRemoveEvent;
use Solspace\Freeform\Events\Bags\BagSetEvent;
use Solspace\Freeform\Library\Bags\AbstractBag;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;
use yii\base\Event;

#[CoversClass(AbstractBag::class)]
#[CoversClass(BagModificationEvent::class)]
class BagModificationNativeTest extends TestCase
{
    use UsesFreeformDispatcher;

    public function testEventsAreNotYiiBased(): void
    {
        foreach ([BagModificationEvent::class, BagGetEvent::class, BagSetEvent::class, BagRemoveEvent::class] as $class) {
            self::assertFalse(is_subclass_of($class, Event::class));
        }
    }

    public function testBagWorksWithoutAnyListeners(): void
    {
        $bag = $this->bag(['a' => 1]);

        self::assertSame(1, $bag->get('a'));
        self::assertSame('fallback', $bag->get('missing', 'fallback'));

        $bag->set('b', 2)->remove('a');

        self::assertSame(['b' => 2], $bag->toArray());
    }

    public function testGetListenersCanReplaceTheReturnedValue(): void
    {
        $this->dispatcher->listen(BagGetEvent::class, static function (BagGetEvent $event): void {
            if ('secret' === $event->getKey()) {
                $event->setValue('masked');
            }
        });

        $bag = $this->bag(['secret' => 'value', 'plain' => 'kept']);

        self::assertSame('masked', $bag->get('secret'));
        self::assertSame('kept', $bag->get('plain'));
        self::assertSame(['secret' => 'value', 'plain' => 'kept'], $bag->toArray(), 'The stored value is untouched.');
    }

    public function testSetAndRemoveEventsCarryTheBagKeyAndValue(): void
    {
        $seen = [];
        $this->dispatcher->listen(BagSetEvent::class, static function (BagSetEvent $event) use (&$seen): void {
            $seen[] = ['set', $event->getKey(), $event->getValue(), $event->getBag()];
        });
        $this->dispatcher->listen(BagRemoveEvent::class, static function (BagRemoveEvent $event) use (&$seen): void {
            $seen[] = ['remove', $event->getKey(), $event->getValue(), $event->getBag()];
        });

        $bag = $this->bag();
        $bag->set('color', 'red');
        $bag->remove('color');

        self::assertSame([['set', 'color', 'red', $bag], ['remove', 'color', 'red', $bag]], $seen);
    }

    public function testPhaseListenersOnlyReceiveTheirOwnPhase(): void
    {
        $phases = [];
        $this->dispatcher->listen(BagSetEvent::class, static function () use (&$phases): void {
            $phases[] = 'set';
        });

        $bag = $this->bag(['a' => 1]);
        $bag->get('a');
        $bag->remove('a');
        $bag->set('a', 2);

        self::assertSame(['set'], $phases);
    }

    private function bag(array $contents = []): AbstractBag
    {
        return new class($contents) extends AbstractBag {};
    }
}
