<?php

namespace Solspace\Freeform\Bundles\Integrations\Providers;

use GuzzleHttp\Client;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;
use yii\base\Event;

class IntegrationClientProvider
{
    public const EVENT_GET_CLIENT = 'get-client';
    public const BACKGROUND_CHECK_OPTIONS = ['connect_timeout' => 3, 'timeout' => 8];

    public function getAuthorizedClient(IntegrationInterface $integration, ?IntegrationModel $backgroundCheck = null): Client
    {
        $event = new GetAuthorizedClientEvent($integration, $backgroundCheck);
        Event::trigger(
            self::class,
            self::EVENT_GET_CLIENT,
            $event,
        );

        $config = $event->getConfig();
        if ($event->getStack()) {
            $config['handler'] = $event->getStack();
        }

        return \Craft::createGuzzleClient($backgroundCheck ? array_replace($config, self::BACKGROUND_CHECK_OPTIONS) : $config);
    }
}
