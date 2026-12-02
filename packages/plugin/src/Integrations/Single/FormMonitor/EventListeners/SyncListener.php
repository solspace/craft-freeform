<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;
use Solspace\Freeform\Integrations\Single\FormMonitor\Transformers\ManifestTransformer;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\LoggerService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class SyncListener extends FeatureBundle
{
    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
        private IntegrationClientProvider $clientProvider,
        private ManifestTransformer $manifestTransformer,
        private LoggerService $loggerService,
    ) {
        app(FreeformDispatcher::class)->listen(AfterSavePersistFormEvent::class, [$this, 'handleSync']);
    }

    public function handleSync(PersistFormEvent $event): void
    {
        $form = $event->getForm();
        $formMonitor = $this->integrationsProvider->getFirstForForm($form, FormMonitor::class);
        if (!$formMonitor) {
            return;
        }

        $client = $this->clientProvider->getAuthorizedClient($formMonitor);

        try {
            $formMonitor->sendManifest($client, $form, $this->manifestTransformer);
        } catch (BadRequestHttpException $exception) {
            $this->loggerService
                ->getLogger('Form Monitor')
                ->error($exception->getMessage())
            ;
        }
    }
}
