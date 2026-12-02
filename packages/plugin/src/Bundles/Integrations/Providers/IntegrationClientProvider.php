<?php

namespace Solspace\Freeform\Bundles\Integrations\Providers;

use GuzzleHttp\Client;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

class IntegrationClientProvider
{
    /**
     * @deprecated 6.0.0 Listen for {@see GetAuthorizedClientEvent} via FreeformDispatcher
     */
    public const EVENT_GET_CLIENT = 'get-client';

    public function getAuthorizedClient(IntegrationInterface $integration): Client
    {
        $event = app(FreeformDispatcher::class)->dispatch(new GetAuthorizedClientEvent($integration));

        $config = $event->getConfig();
        if ($event->getStack()) {
            $config['handler'] = $event->getStack();
        }

        return GuzzleHelper::client($config);
    }
}
