<?php

namespace Solspace\Freeform\Tests\Events\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Jobs\QueueJobEvent;
use Solspace\Freeform\Events\Notifications\PrepareSendNotificationEvent;
use Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners\EmailOverrides;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\LegacyQueuePayload;
use Solspace\Freeform\Jobs\PurgeActivityJob;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(QueueJobEvent::class)]
#[CoversClass(LegacyQueuePayload::class)]
#[CoversClass(EmailOverrides::class)]
class QueueJobNativeTest extends TestCase
{
    public function testStoredActivityPurgeConvertsToANativeJobAndKeepsItsProgressIdentity(): void
    {
        $job = new PurgeActivityJob(['throughId' => 42]);
        $payload = [
            'uuid' => 'test-activity-purge',
            'displayName' => 'craft\queue\LegacyJobWrapper',
            'timeout' => 120,
            'data' => [
                'commandName' => 'craft\queue\LegacyJobWrapper',
                'command' => self::legacyWrapper(serialize($job)),
            ],
        ];

        $converted = LegacyQueuePayload::convert(json_encode($payload, \JSON_THROW_ON_ERROR));
        self::assertNotNull($converted);
        $decoded = json_decode($converted, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($payload['uuid'], $decoded['uuid']);
        self::assertSame($payload['timeout'], $decoded['timeout']);
        self::assertSame(PurgeActivityJob::DESCRIPTION, $decoded['displayName']);
        self::assertSame(PurgeActivityJob::DESCRIPTION, $job->displayName());
        self::assertSame(PurgeActivityJob::class, $decoded['data']['commandName']);
        $restored = unserialize($decoded['data']['command'], ['allowed_classes' => [PurgeActivityJob::class]]);
        self::assertInstanceOf(PurgeActivityJob::class, $restored);
        self::assertSame(42, $restored->throughId);
        self::assertNull(LegacyQueuePayload::convert($converted));
    }

    public function testAnotherPluginsLegacyJobIsLeftAlone(): void
    {
        $payload = [
            'data' => [
                'commandName' => 'craft\queue\LegacyJobWrapper',
                'command' => self::legacyWrapper(serialize(new \stdClass())),
            ],
        ];

        self::assertNull(LegacyQueuePayload::convert(json_encode($payload, \JSON_THROW_ON_ERROR)));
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

    private static function legacyWrapper(string $command): string
    {
        $class = 'craft\queue\LegacyJobWrapper';
        $property = "\0".$class."\0legacyJob";

        return \sprintf('O:%d:"%s":1:{%s%s}', \strlen($class), $class, serialize($property), $command);
    }
}
