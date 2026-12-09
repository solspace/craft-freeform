<?php

namespace Solspace\Freeform\Integrations\Single\UrlParameterTracking\EventListeners;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\Providers\CookieConfigurationProvider;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\Services\UrlParameterTrackingResolver;
use Solspace\Freeform\Library\Bundles\FeatureBundle;

class RequestCookiePersistence extends FeatureBundle
{
    public function __construct(
        private CookieConfigurationProvider $cookieConfigurationProvider,
        private UrlParameterTrackingResolver $resolver,
    ) {
        // Persist tracking cookies before the response is sent (Set-Cookie).
        SoftEvent::listen(RequestHandled::class, [$this, 'persistRequestValues']);
    }

    public function persistRequestValues(): void
    {
        if (app()->runningInConsole() || !request()->isSiteRequest()) {
            return;
        }

        $config = $this->cookieConfigurationProvider->getConfiguration();
        $trackedParameters = $config->parameters;
        $ttlMinutes = $config->ttlMinutes;

        $isRequestEmpty = !$this->resolver->requestContainsValues($trackedParameters);
        if ($isRequestEmpty) {
            return;
        }

        $this->resolver->persistCookieValues($trackedParameters, $ttlMinutes);
    }
}
