<?php

namespace Solspace\Freeform\Integrations\Single\UrlParameterTracking\EventListeners;

use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Integrations\AfterDeleteEvent;
use Solspace\Freeform\Events\Integrations\AfterSaveEvent;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\Providers\CookieConfigurationProvider;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class CookieConfigurationInvalidation extends FeatureBundle
{
    public function __construct(
        private CookieConfigurationProvider $cookieConfigurationProvider,
    ) {
        $dispatcher = app(FreeformDispatcher::class);
        $dispatcher->listen(AfterSaveEvent::class, [$this, 'invalidate']);
        $dispatcher->listen(AfterDeleteEvent::class, [$this, 'invalidate']);
        $dispatcher->listen(AfterSavePersistFormEvent::class, [$this, 'invalidate']);
    }

    public function invalidate(): void
    {
        $this->cookieConfigurationProvider->invalidate();
    }
}
