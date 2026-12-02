<?php

namespace Solspace\Freeform\Integrations\Single\UrlParameterTracking\Providers;

use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\DTO\UrlParamConfig;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\UrlParameterTracking;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Services\FormsService;

class CookieConfigurationProvider
{
    public const CACHE_KEY = 'freeform.url-parameter-tracking.cookie-configuration';
    public const CACHE_TAG = 'freeform.url-parameter-tracking';
    public const CACHE_TTL = 60 * 60 * 12; // 12 hours

    public function __construct(
        private FormsService $formsService,
        private FormIntegrationsProvider $integrationsProvider,
    ) {}

    public function getConfiguration(): UrlParamConfig
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (!\is_array($cached)) {
            $cached = $this->computeConfiguration();
            Cache::put(self::CACHE_KEY, $cached, self::CACHE_TTL);
        }

        $config = new UrlParamConfig();
        $config->parameters = array_values(array_map('strval', (array) ($cached['parameters'] ?? [])));
        $config->ttlMinutes = (int) ($cached['ttlMinutes'] ?? UrlParameterTracking::DEFAULT_COOKIE_TTL_MINUTES);

        return $config;
    }

    public function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{parameters: list<string>, ttlMinutes: int}
     */
    private function computeConfiguration(): array
    {
        $parameters = [];
        $ttlMinutes = UrlParameterTracking::DEFAULT_COOKIE_TTL_MINUTES;

        $hasIntegration = IntegrationRecord::find()
            ->where(['class' => UrlParameterTracking::class])
            ->exists()
        ;

        if (!$hasIntegration) {
            return [
                'parameters' => [],
                'ttlMinutes' => $ttlMinutes,
            ];
        }

        foreach ($this->formsService->getAllForms() as $form) {
            $integration = $this->integrationsProvider->getSingleton(
                $form,
                UrlParameterTracking::class,
                static fn ($integration) => $integration->isEnabled() && $integration->isStoreInCookies()
            );

            if (!$integration) {
                continue;
            }

            $parameters = array_merge($parameters, $integration->getCombinedParameters());
            $ttlMinutes = max($ttlMinutes, $integration->getCookieTtlMinutes());
        }

        $parameters = array_values(array_unique($parameters));
        sort($parameters);

        return [
            'parameters' => $parameters,
            'ttlMinutes' => $ttlMinutes,
        ];
    }
}
