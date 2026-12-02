<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Integrations\CRM\Pipedrive\EventListeners;

use Solspace\Freeform\Events\Integrations\OAuth2\AfterAuthorizeTokenEvent;
use Solspace\Freeform\Events\Integrations\OAuth2\InitiateAuthenticationFlowEvent;
use Solspace\Freeform\Integrations\CRM\Pipedrive\PipedriveIntegrationInterface;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Integrations\CRMIntegrationNotFoundException;

class PipedriveTokenListener extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $bus = $dispatcher ?? app(FreeformDispatcher::class);

        $bus->listen(InitiateAuthenticationFlowEvent::class, [$this, 'onInitAuthentication']);

        $bus->listen(AfterAuthorizeTokenEvent::class, [$this, 'onAfterAuthorize']);
    }

    public function onInitAuthentication(InitiateAuthenticationFlowEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof PipedriveIntegrationInterface) {
            return;
        }

        $event->add('scope', 'base search:read contacts:full deals:full leads:full');
    }

    public function onAfterAuthorize(AfterAuthorizeTokenEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof PipedriveIntegrationInterface) {
            return;
        }

        $payload = $event->getResponsePayload();

        if (!isset($payload->api_domain)) {
            throw new CRMIntegrationNotFoundException("Pipedrive response data doesn't contain the instance API Domain");
        }

        $integration->setApiDomain($payload->api_domain);
    }
}
