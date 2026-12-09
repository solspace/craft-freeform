<?php

namespace Solspace\Freeform\Events\Integrations;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class BuildMappingContextEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private IntegrationInterface $integration,
        private array $context = [],
    ) {
        $this->context['form'] = $form;
        $this->context['integration'] = $integration;
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getContext(): array
    {
        return $this->context;
    }

    public function setContext(array $context): self
    {
        $this->context = $context;

        return $this;
    }

    public function addContext(string $key, mixed $value): self
    {
        $this->context[$key] = $value;

        return $this;
    }
}
