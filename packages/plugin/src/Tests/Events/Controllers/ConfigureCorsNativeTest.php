<?php

namespace Solspace\Freeform\Tests\Events\Controllers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Controllers\ConfigureCORSEvent;
use Solspace\Freeform\Http\Controllers\Submit\SubmitController;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(ConfigureCORSEvent::class)]
class ConfigureCorsNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(ConfigureCORSEvent::class, Event::class));
    }

    public function testDispatcherListenersMutateHeaders(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(ConfigureCORSEvent::class, static function (ConfigureCORSEvent $event): void {
            $event->add('Access-Control-Max-Age', 60);
            $event->remove('Access-Control-Request-Headers');
        });

        $event = $dispatcher->dispatch(new ConfigureCORSEvent([
            'Access-Control-Max-Age' => 86400,
            'Access-Control-Request-Headers' => ['Content-Type'],
            'Origin' => ['*'],
        ]));

        $this->assertSame(['Access-Control-Max-Age' => 60, 'Origin' => ['*']], $event->getHeaders());
    }

    public function testNativeSubmitControllerAppliesDispatchedHeaders(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $dispatcher->listen(ConfigureCORSEvent::class, static function (ConfigureCORSEvent $event): void {
            $event->add('Origin', ['https://app.example.com']);
            $event->add('Access-Control-Max-Age', 30);
        });

        $cors = $dispatcher
            ->dispatch(new ConfigureCORSEvent(SubmitController::defaultCorsConfig(['*'])))
            ->getHeaders()
        ;

        $allowed = SubmitController::toResponseHeaders($cors, 'https://app.example.com', true);
        $this->assertSame('https://app.example.com', $allowed['Access-Control-Allow-Origin']);
        $this->assertSame('30', $allowed['Access-Control-Max-Age']);
        $this->assertSame('POST, OPTIONS', $allowed['Access-Control-Allow-Methods']);

        $denied = SubmitController::toResponseHeaders($cors, 'https://evil.example.com', true);
        $this->assertArrayNotHasKey('Access-Control-Allow-Origin', $denied);
    }
}
