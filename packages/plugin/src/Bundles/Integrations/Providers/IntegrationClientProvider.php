<?php

namespace Solspace\Freeform\Bundles\Integrations\Providers;

use GuzzleHttp\Client;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;

class IntegrationClientProvider
{
    /**
     * @deprecated 6.0.0 Listen for {@see GetAuthorizedClientEvent} via FreeformDispatcher
     */
    public const EVENT_GET_CLIENT = 'get-client';
    public const BACKGROUND_CHECK_OPTIONS = ['connect_timeout' => 3, 'timeout' => 8];

    public function getAuthorizedClient(IntegrationInterface $integration, ?IntegrationModel $backgroundCheck = null): Client
    {
        $event = app(FreeformDispatcher::class)->dispatch(new GetAuthorizedClientEvent($integration, $backgroundCheck));

        $config = $event->getConfig();
        if ($event->getStack()) {
            $config['handler'] = $event->getStack();
        }

        return GuzzleHelper::client($backgroundCheck ? array_replace($config, self::BACKGROUND_CHECK_OPTIONS) : $config);
    }
}
