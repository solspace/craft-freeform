<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Honeypot\RenderHoneypotEvent;
use Solspace\Freeform\Events\Integrations\UrlParameterTracking\PrepareParametersEvent;
use Solspace\Freeform\Events\PostForwarding\PostForwardingEvent;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\Services\UrlParameterTrackingResolver;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;
use yii\base\Event;

#[CoversClass(RenderHoneypotEvent::class)]
#[CoversClass(PostForwardingEvent::class)]
#[CoversClass(PrepareParametersEvent::class)]
#[CoversClass(UrlParameterTrackingResolver::class)]
class SingleIntegrationNativeTest extends TestCase
{
    use UsesFreeformDispatcher;

    public function testEventsAreNotYiiBased(): void
    {
        foreach ([RenderHoneypotEvent::class, PostForwardingEvent::class, PrepareParametersEvent::class] as $class) {
            self::assertFalse(is_subclass_of($class, Event::class), $class);
        }

        self::assertTrue(is_subclass_of(PostForwardingEvent::class, CancelableEvent::class));
    }

    public function testHoneypotListenersCanReplaceTheMarkup(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(RenderHoneypotEvent::class, static function (RenderHoneypotEvent $event): void {
            $event->setOutput($event->getOutput().'<!-- extra -->');
        });

        $event = $dispatcher->dispatch(new RenderHoneypotEvent('<div></div>'));

        self::assertSame('<div></div><!-- extra -->', $event->getOutput());
        self::assertSame(['output'], $event->fields());
    }

    public function testPostForwardingListenersCanAlterTheRequestAndCancelIt(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(PostForwardingEvent::class, static function (PostForwardingEvent $event): void {
            $event->setUrl('https://example.test/override');
            $event->addOption('timeout', 5);
            $event->addPayload('extra', 'value');
            $event->isValid = false;
        });

        $event = $dispatcher->dispatch(new PostForwardingEvent(
            new Client(),
            new Request('POST', 'https://example.test/original'),
            'https://example.test/original',
            [],
            ['name' => 'Jane'],
        ));

        self::assertFalse($event->isValid);
        self::assertSame('https://example.test/override', $event->getUrl());
        self::assertSame(['timeout' => 5], $event->getOptions());
        self::assertSame(['name' => 'Jane', 'extra' => 'value'], $event->getPayload());
    }

    public function testUrlParameterResolverPreparesValuesThroughTheDispatcher(): void
    {
        $this->dispatcher->listen(PrepareParametersEvent::class, static function (PrepareParametersEvent $event): void {
            self::assertSame(['utm_source'], $event->getTrackedParameters());
            $event->set('utm_source', strtoupper($event->getValues()['utm_source']));
            $event->set('campaign', 'spring');
        });

        $resolver = new UrlParameterTrackingResolver($this->createStub(FormIntegrationsProvider::class));
        $prepare = new \ReflectionMethod($resolver, 'prepareValues');

        self::assertSame(
            ['utm_source' => 'NEWSLETTER', 'campaign' => 'spring'],
            $prepare->invoke($resolver, ['utm_source' => 'newsletter'], ['utm_source']),
        );
    }
}
