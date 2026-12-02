<?php

namespace Solspace\Freeform\Integrations\EmailMarketing\Mailchimp\EventListeners;

use Solspace\Freeform\Events\Integrations\OAuth2\AfterAuthorizeTokenEvent;
use Solspace\Freeform\Integrations\EmailMarketing\MailChimp\MailchimpIntegrationInterface;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;

class MailchimpTokenListener extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $bus = $dispatcher ?? app(FreeformDispatcher::class);

        $bus->listen(AfterAuthorizeTokenEvent::class, [$this, 'onAfterAuthorize']);
    }

    public function onAfterAuthorize(AfterAuthorizeTokenEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof MailchimpIntegrationInterface) {
            return;
        }

        $payload = $event->getResponsePayload();

        $client = GuzzleHelper::client([
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'OAuth '.$payload->access_token,
            ],
        ]);

        $response = $client->get('https://login.mailchimp.com/oauth2/metadata');

        $metadata = json_decode((string) $response->getBody());

        $integration->setDataCenter($metadata->dc);
    }
}
