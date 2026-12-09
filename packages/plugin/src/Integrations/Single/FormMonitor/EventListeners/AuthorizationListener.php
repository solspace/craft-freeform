<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Events\Integrations\AuthorizeIntegrationEvent;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Records\IntegrationRecord;

class AuthorizationListener extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $bus = $dispatcher ?? app(FreeformDispatcher::class);
        $bus->listen(GetAuthorizedClientEvent::class, [$this, 'onGetClient']);
        $bus->listen(AuthorizeIntegrationEvent::class, [$this, 'onAuthorize']);
    }

    public function onGetClient(GetAuthorizedClientEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof FormMonitor) {
            return;
        }

        $licenseKey = $this->getLicenseKey();
        $storedLicenseKey = $integration->getStoredLicenseKey();

        if ($storedLicenseKey && $storedLicenseKey !== $licenseKey) {
            $this->disableIntegration();
        }

        $event->addConfig([
            'headers' => [
                'Authorization' => 'Token '.$integration->getApiKey(),
                'X-License-Key' => $licenseKey,
                'X-Craft-Version' => Cms::version(),
                'X-Freeform-Version' => Freeform::getInstance()->getVersion(),
            ],
        ]);
    }

    public function onAuthorize(AuthorizeIntegrationEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof FormMonitor) {
            return;
        }

        if (!$integration->isEnabled()) {
            return;
        }

        $licenseKey = $this->getLicenseKey();
        $storedLicenseKey = $integration->getStoredLicenseKey();

        $payload = [
            'url' => Sites::getPrimarySite()->baseUrl,
            'email' => $integration->getEmail(),
            'key' => $licenseKey,
            'siteName' => $integration->getSiteName(),
            'timeZone' => Cms::timezone() ?? 'UTC',
        ];

        // Always include oldKey if changed
        if ($storedLicenseKey && $storedLicenseKey !== $licenseKey) {
            $payload['oldKey'] = $storedLicenseKey;
        }

        $client = GuzzleHelper::client();
        $response = $client->post(
            $integration->getApiRootUrl().'/handshake',
            ['json' => $payload]
        );

        $body = (string) $response->getBody();
        $json = json_decode($body);

        if (409 === $response->getStatusCode()) {
            $this->disableIntegration();

            throw new IntegrationException('Failed to authorize Form Monitor: Freeform license key has changed. Please contact support.');
        }

        if (201 !== $response->getStatusCode()) {
            throw new IntegrationException('Failed to authorize Form Monitor: '.$body);
        }

        if (!isset($json->apiKey)) {
            throw new IntegrationException('Failed to authorize Form Monitor: No API Key present.');
        }

        if (!isset($json->requestToken)) {
            throw new IntegrationException('Failed to authorize Form Monitor: No Request Token present.');
        }

        $integration->setApiKey($json->apiKey);
        $integration->setRequestToken($json->requestToken);
        $integration->setStoredLicenseKey($licenseKey);

        Freeform::getInstance()->integrations->save($event->getModel(), $event->getIntegration());
    }

    private function getLicenseKey(): string
    {
        $plugin = Plugins::getPlugin('freeform');
        $key = Plugins::getPluginLicenseKey($plugin->handle);

        return (string) $key;
    }

    private function disableIntegration(): void
    {
        $record = IntegrationRecord::find()
            ->where(['class' => FormMonitor::class])
            ->one()
        ;

        if ($record) {
            $record->enabled = false;
            $record->save();
        }
    }
}
