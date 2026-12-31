<?php

namespace Solspace\Freeform\Bundles\Form\HiddenInputs;

use CraftCms\Cms\Support\Facades\ResponseHeaders;
use CraftCms\Cms\Support\Html;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Settings;

class CsrfInput extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        if (!$this->isCSRFEnabled()) {
            return;
        }

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderAfterOpenTagEvent::class, [$this, 'attachInput'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AttachFormAttributesEvent::class, [$this, 'attachCsrfAttribute'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(OutputAsJsonEvent::class, [$this, 'attachToJson'])
        ;
    }

    public function attachInput(RenderTagEvent $event): void
    {
        if ($event->getForm()->isPreview()) {
            return;
        }

        if (!$this->isCSRFEnabled()) {
            return;
        }

        if ($this->isAsyncCSRFEnabled()) {
            $refresh = $this->plugin()->settings->getSettingsModel()->csrfRefresh ?? Settings::CSRF_REFRESH_ONCE;
            if (Settings::CSRF_REFRESH_NONE !== $refresh) {
                return;
            }
        } else {
            $this->setNoCacheHeaders();
        }

        $event->addChunk(Html::csrfInput());
    }

    public function attachCsrfAttribute(AttachFormAttributesEvent $event): void
    {
        if ($event->getForm()->isPreview()) {
            return;
        }

        if (!$this->isCSRFEnabled()) {
            return;
        }

        $attributes = $event->getForm()->getAttributes();

        if (!$this->isAsyncCSRFEnabled()) {
            $attributes->set('data-csrf-name', $this->csrfParam());

            return;
        }

        $refresh = $this->plugin()->settings->getSettingsModel()->csrfRefresh ?? Settings::CSRF_REFRESH_ONCE;

        $attributes->set('data-csrf-refresh', $refresh);
    }

    public function attachToJson(OutputAsJsonEvent $event): void
    {
        if ($event->getForm()->isPreview()) {
            return;
        }

        if (!$this->isCSRFEnabled()) {
            return;
        }

        if (!$this->isAsyncCSRFEnabled()) {
            $this->setNoCacheHeaders();
        }

        $csrfTokenName = $this->csrfParam();
        $csrfTokenValue = csrf_token();

        $event->add('csrfToken', [
            'name' => $csrfTokenName,
            'value' => $csrfTokenValue,
        ]);

        /*
         * @deprecated - this attribute is no longer used
         *
         * @remove - Freeform 6.0
         */
        $event->add('csrf', [
            'name' => $csrfTokenName,
            'value' => $csrfTokenValue,
            'token' => $csrfTokenValue,
        ]);
    }

    private function isCSRFEnabled(): bool
    {
        // Craft 6 validates CSRF through Laravel middleware; front-end forms always get a token.
        return true;
    }

    private function isAsyncCSRFEnabled(): bool
    {
        // Deprecated in Craft 6 — front-end forms always need a CSRF input.
        return false;
    }

    private function csrfParam(): string
    {
        return (string) config('session.csrf_token_name', '_token');
    }

    private function setNoCacheHeaders(): void
    {
        if (app()->runningInConsole()) {
            return;
        }

        $headers = ResponseHeaders::getFacadeRoot();
        if (method_exists($headers, 'cacheControl')) {
            $headers->cacheControl()->preventCaching();

            return;
        }

        // Older Craft 6 betas only expose the original cache header API.
        $headers->noCache();
    }
}
