<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\GenerateLinksEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(GenerateLinksEvent::class)]
class GenerateLinksNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(GenerateLinksEvent::class, Event::class));
    }

    public function testDispatcherDeliversGenerateLinksEvent(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $seen = false;

        $dispatcher->listen(
            GenerateLinksEvent::class,
            static function (GenerateLinksEvent $event) use (&$seen): void {
                $seen = true;
                $event->add('Submissions', 'submissions', null, 'linkList', 3);
            }
        );

        $formData = (object) ['id' => 1];
        $event = $dispatcher->dispatch(new GenerateLinksEvent(new \stdClass(), $formData));

        $this->assertTrue($seen);
        $this->assertCount(1, $event->getLinks());
    }
}
