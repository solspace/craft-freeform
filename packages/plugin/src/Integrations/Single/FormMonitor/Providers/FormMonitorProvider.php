<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\Providers;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;

class FormMonitorProvider
{
    private const HEADER_FORM_ID = 'X-Form-Monitor-Form-Id';
    private const HEADER_TOKEN = 'X-Form-Monitor-Token';
    private const HEADER_REQUEST_ID = 'X-Form-Monitor-Request-Id';
    private array $requestCache = [];

    public function __construct(
        private FormIntegrationsProvider $integrationsProvider,
    ) {}

    public function isRequestFromFormMonitor(Form $form): bool
    {
        if (!\array_key_exists($form->getId(), $this->requestCache)) {
            $this->requestCache[$form->getId()] = $this->handleRequest($form);
        }

        return $this->requestCache[$form->getId()];
    }

    public function getRequestId(Form $form): ?string
    {
        if (!$this->isRequestFromFormMonitor($form)) {
            return null;
        }

        $id = request()->header(self::HEADER_REQUEST_ID);

        return \is_string($id) && '' !== $id ? $id : null;
    }

    public function isFormMonitorEnabled(): bool
    {
        try {
            return DB::table('freeform_forms_integrations as fi')
                ->join('freeform_integrations as i', 'i.id', '=', 'fi.integrationId')
                ->where('fi.enabled', true)
                ->where('i.class', FormMonitor::class)
                ->exists()
            ;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function getFormMonitor(Form $form): ?FormMonitor
    {
        return $this->integrationsProvider->getFirstForForm($form, FormMonitor::class);
    }

    /**
     * Check if headers indicate this is a Form Monitor request.
     * Useful when checking job headers that were set during job preparation.
     */
    public function isFormMonitorRequestFromHeaders(array $headers): bool
    {
        if (!isset($headers['X-Form-Monitor']) || 'true' !== (string) $headers['X-Form-Monitor']) {
            return false;
        }

        if (!isset($headers['X-Form-Monitor-Request-Id']) || empty($headers['X-Form-Monitor-Request-Id'])) {
            return false;
        }

        return true;
    }

    private function handleRequest(Form $form): bool
    {
        if (app()->runningInConsole()) {
            return false;
        }

        $formId = request()->header(self::HEADER_FORM_ID);
        if (!$formId || (int) $formId !== $form->getId()) {
            return false;
        }

        $token = request()->header(self::HEADER_TOKEN);
        if (!$token) {
            return false;
        }

        $formMonitor = $this->getFormMonitor($form);
        if (!$formMonitor) {
            return false;
        }

        return $formMonitor->getRequestToken() === $token;
    }
}
