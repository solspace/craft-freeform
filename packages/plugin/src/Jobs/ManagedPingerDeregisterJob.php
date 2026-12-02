<?php

namespace Solspace\Freeform\Jobs;

use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;
use Solspace\Freeform\Records\IntegrationRecord;

class ManagedPingerDeregisterJob extends FreeformJob
{
    public function execute($queue): void
    {
        $settings = Freeform::getInstance()->settings->getSettingsModel();

        // Locate Form Monitor integration
        $record = IntegrationRecord::find()->where(['class' => FormMonitor::class])->one();
        if (!$record) {
            return;
        }

        $integrationModel = Freeform::getInstance()->integrations->getById((int) $record->id);
        if (!$integrationModel) {
            return;
        }

        $formMonitor = $integrationModel->getIntegrationObject();
        if (!$formMonitor instanceof FormMonitor) {
            return;
        }

        $clientProvider = app(IntegrationClientProvider::class);
        $client = $clientProvider->getAuthorizedClient($formMonitor);

        $endpoint = rtrim($formMonitor->getApiRootUrl(), '/').'/pinger/deregister';

        try {
            $client->post($endpoint, [
                'json' => [],
                'timeout' => 5,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ManagedPingerDeregisterJob failed: '.$e->getMessage(), ['category' => __METHOD__]);
        }
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Disable Pinging Service');
    }
}
