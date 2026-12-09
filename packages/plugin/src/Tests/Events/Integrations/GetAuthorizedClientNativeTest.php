<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(GetAuthorizedClientEvent::class)]
class GetAuthorizedClientNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        $this->assertFalse(is_subclass_of(GetAuthorizedClientEvent::class, Event::class));
    }

    public function testDispatcherDeliversGetAuthorizedClientEvent(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $integration = $this->createStub(IntegrationInterface::class);

        $dispatcher->listen(
            GetAuthorizedClientEvent::class,
            static function (GetAuthorizedClientEvent $event): void {
                $event->addConfig(['timeout' => 15]);
            }
        );

        $event = $dispatcher->dispatch(new GetAuthorizedClientEvent($integration));

        $this->assertSame(['timeout' => 15], $event->getConfig());
        $this->assertSame($integration, $event->getIntegration());
    }
}
