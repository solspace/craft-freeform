<?php

namespace Solspace\Freeform\Integrations\EmailMarketing\ConstantContact\EventListeners;

use Solspace\Freeform\Events\Integrations\OAuth2\InitiateAuthenticationFlowEvent;
use Solspace\Freeform\Integrations\EmailMarketing\ConstantContact\ConstantContactIntegrationInterface;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ConstantContactTokenListener extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $bus = $dispatcher ?? app(FreeformDispatcher::class);

        $bus->listen(InitiateAuthenticationFlowEvent::class, [$this, 'onInitAuthentication']);
    }

    public function onInitAuthentication(InitiateAuthenticationFlowEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof ConstantContactIntegrationInterface) {
            return;
        }

        $event->add('scope', 'offline_access contact_data account_read account_update campaign_data');
    }
}
