<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Records\Form\FormSiteRecord;

class SitesPersistence extends FeatureBundle
{
    public function __construct()
    {
        app(FreeformDispatcher::class)->listen(UpsertPersistFormEvent::class, [$this, 'handleSiteUpdate']);
    }

    public static function getPriority(): int
    {
        return 400;
    }

    public function handleSiteUpdate(PersistFormEvent $event): void
    {
        if ($event->hasErrors()) {
            return;
        }

        $payload = $event->getPayload()?->form;
        if (null === $payload) {
            return;
        }

        $sites = $payload?->settings?->general?->sites;
        if (!$sites || !\is_array($sites)) {
            return;
        }

        $formId = $event->getForm()->getId();
        FormSiteRecord::updateSitesForForm($formId, $sites);
    }
}
