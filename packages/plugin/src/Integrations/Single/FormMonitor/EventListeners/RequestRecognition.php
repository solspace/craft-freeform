<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

use Solspace\Freeform\Events\Forms\DisableFunctionalityEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class RequestRecognition extends FeatureBundle
{
    public function __construct(
        private FormMonitorProvider $provider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(DisableFunctionalityEvent::class, [$this, 'handleFunctionality'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SubmitEvent::class, [$this, 'handleSubmit'])
        ;
    }

    public function handleFunctionality(DisableFunctionalityEvent $event): void
    {
        $form = $event->getForm();
        $isRequestFromFormMonitor = $this->provider->isRequestFromFormMonitor($form);
        if (!$isRequestFromFormMonitor) {
            return;
        }

        $event->setSettings([
            'api' => true,
            'elements' => true,
            'payments' => true,
            'webhooks' => true,
            'captchas' => true,
            'honeypot' => true,
            'javascriptTest' => true,
        ]);
    }

    public function handleSubmit(SubmitEvent $event): void
    {
        $form = $event->getForm();
        $isRequestFromFormMonitor = $this->provider->isRequestFromFormMonitor($form);
        if (!$isRequestFromFormMonitor) {
            return;
        }

        $submission = $event->getSubmission();
        $submission->isHidden = true;
        $submission->requestId = $this->provider->getRequestId($form);
    }
}
