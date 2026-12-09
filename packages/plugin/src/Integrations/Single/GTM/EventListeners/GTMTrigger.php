<?php

namespace Solspace\Freeform\Integrations\Single\GTM\EventListeners;

use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\PrepareAjaxResponsePayloadEvent;
use Solspace\Freeform\Events\Forms\RenderAfterClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Integrations\Single\GTM\GTM;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class GTMTrigger extends FeatureBundle
{
    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AttachFormAttributesEvent::class, [$this, 'attachGtmAttribute'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(CollectScriptsEvent::class, [$this, 'collectScripts'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderAfterClosingTagEvent::class, [$this, 'attachScript'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(OutputAsJsonEvent::class, [$this, 'attachToJson'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(PrepareAjaxResponsePayloadEvent::class, [$this, 'attachToAjaxPayload'])
        ;
    }

    public function attachToAjaxPayload(PrepareAjaxResponsePayloadEvent $event): void
    {
        $form = $event->getForm();
        $integration = $this->integrationsProvider->getSingleton($form, GTM::class);
        if (!$integration) {
            return;
        }

        $payload = $event->getPayload();
        $eligible = true === ($payload['success'] ?? false) && true === ($payload['finished'] ?? false)
            && empty($payload['duplicate']) && empty($payload['actions']) && !($form->getSubmission()?->isSpam ?? false);
        $event->add('gtm', [
            'eligible' => $eligible,
            'eventName' => $integration->getEventName() ?: 'form-submission',
            'parameters' => $eligible ? $integration->getEventParameters($form, $payload['values'] ?? []) : new \stdClass(),
        ]);
    }

    public function attachGtmAttribute(AttachFormAttributesEvent $event): void
    {
        $form = $event->getForm();

        $integration = $this->integrationsProvider->getSingleton($form, GTM::class);
        if (!$integration) {
            return;
        }

        $attributes = $form->getAttributes();

        if ($integration->getContainerId()) {
            $attributes->replace('data-gtm-id', $integration->getContainerId());
        }

        $attributes->replace('data-gtm-event', $integration->getEventName() ?: 'form-submission');
    }

    public function collectScripts(CollectScriptsEvent $event): void
    {
        $event->addScript('gtm', 'js/scripts/front-end/integrations/gtm/gtm.js');
    }

    public function attachScript(RenderTagEvent $event): void
    {
        $form = $event->getForm();

        $integration = $this->integrationsProvider->getSingleton($form, GTM::class);
        if (!$integration) {
            return;
        }

        $event->addScript('js/scripts/front-end/integrations/gtm/gtm.js');

        $containerId = $integration->getContainerId();
        if (!$containerId) {
            return;
        }

        $event->addChunk(
            <<<'GTMSCRIPT'
                <!-- Google Tag Manager (noscript) -->
                <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ containerId }}"
                height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
                <!-- End Google Tag Manager (noscript) -->
                GTMSCRIPT,
            ['containerId' => $containerId],
        );
    }

    public function attachToJson(OutputAsJsonEvent $event): void
    {
        $form = $event->getForm();
        $integration = $this->integrationsProvider->getSingleton($form, GTM::class);
        if (!$integration) {
            return;
        }

        $event->add('gtm', [
            'containerId' => $integration->getContainerId(),
            'eventName' => $integration->getEventName(),
        ]);
    }
}
