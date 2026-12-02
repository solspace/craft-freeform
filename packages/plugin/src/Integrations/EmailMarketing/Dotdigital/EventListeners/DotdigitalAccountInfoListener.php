<?php

namespace Solspace\Freeform\Integrations\EmailMarketing\Dotdigital\EventListeners;

use Solspace\Freeform\Events\Integrations\BeforeSaveEvent;
use Solspace\Freeform\Events\Integrations\SaveEvent;
use Solspace\Freeform\Integrations\EmailMarketing\Dotdigital\DotdigitalIntegrationInterface;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;

class DotdigitalAccountInfoListener extends FeatureBundle
{
    public function __construct()
    {
        app(FreeformDispatcher::class)->listen(BeforeSaveEvent::class, [$this, 'processAccountInfo']);
    }

    public function processAccountInfo(SaveEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof DotdigitalIntegrationInterface) {
            return;
        }

        $client = GuzzleHelper::client([
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'auth' => [
                $integration->getApiUserEmail(),
                $integration->getApiUserPassword(),
            ],
        ]);

        $response = $client->get('https://r1-api.dotdigital.com/v2/account-info');

        $json = json_decode((string) $response->getBody());

        if (isset($json)) {
            $properties = array_filter($json->properties, static fn ($property) => 'ApiEndpoint' === $property->name);
            $properties = array_values($properties);

            if (!empty($properties) && \count($properties) > 0) {
                $integration->setApiUrl(str_replace('dotmailer.com', 'dotdigital.com', $properties[0]->value));
            }
        }
    }
}
