<?php

namespace Solspace\Freeform\Tests\Events\Jobs;

use craft\queue\LegacyJobWrapper;
use Illuminate\Contracts\Queue\ShouldQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Events\Notifications\PrepareSendNotificationEvent;
use Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners\EmailOverrides;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\PurgeActivityJob;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(QueueJobEvent::class)]
#[CoversClass(EmailOverrides::class)]
class QueueJobNativeTest extends TestCase
{
    public function testQueuedActivityPurgeStillDeserializesInTheLegacyWrapper(): void
    {
        $job = new PurgeActivityJob(['throughId' => 42]);
        $wrapped = unserialize(serialize(new LegacyJobWrapper($job)), [
            'allowed_classes' => [LegacyJobWrapper::class, PurgeActivityJob::class],
        ]);

        self::assertInstanceOf(PurgeActivityJob::class, $wrapped->getLegacyJob());
        self::assertSame(42, $wrapped->getLegacyJob()->throughId);
    }

    public function testEventIsNativeAndCancelable(): void
    {
        self::assertFalse(is_subclass_of(QueueJobEvent::class, Event::class));
        self::assertTrue(is_subclass_of(QueueJobEvent::class, CancelableEvent::class));
    }

    public function testListenersCanChangePriorityAndBypassTheQueue(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(QueueJobEvent::class, static function (QueueJobEvent $event): void {
            $event->setPriority(5);
            $event->bypassQueue();
        });

        $event = $dispatcher->dispatch(new QueueJobEvent($this->createStub(ShouldQueue::class), 100, true));

        self::assertSame(5, $event->getPriority());
        self::assertFalse($event->shouldQueue());
        self::assertTrue($event->isBypassQueue());
    }

    public function testFormMonitorEmailOverridesListensOnTheDispatcher(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new EmailOverrides($this->createStub(FormMonitorProvider::class), $this->createStub(FormsService::class), $dispatcher);

        self::assertTrue($dispatcher->hasListeners(PrepareSendNotificationEvent::class));
        self::assertTrue($dispatcher->hasListeners(QueueJobEvent::class));
    }

    public function testFormMonitorBypassesTheQueueForItsOwnNotificationJobs(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $provider = $this->createStub(FormMonitorProvider::class);
        $provider->method('isFormMonitorRequestFromHeaders')->willReturn(true);
        new EmailOverrides($provider, $this->createStub(FormsService::class), $dispatcher);

        $job = (new \ReflectionClass(SendNotificationsJob::class))->newInstanceWithoutConstructor();
        $job->headers = ['X-Form-Monitor' => 'true'];

        $event = $dispatcher->dispatch(new QueueJobEvent($job));

        self::assertFalse($event->shouldQueue());
    }
}
