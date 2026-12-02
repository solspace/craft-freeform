<?php

namespace Solspace\Freeform\Events\Integrations\ElementIntegrations;

use CraftCms\Cms\Field\Contracts\FieldInterface as CraftFieldInterface;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Fields\FieldInterface as FreeformFieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Separate from the CRM {@see \Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent}.
 * Listeners receive every element integration value, so they must check {@see getIntegration()}.
 * Set `$event->isValid = false` to skip the value entirely.
 */
class ProcessValueEvent extends CancelableEvent
{
    public function __construct(
        private IntegrationInterface $integration,
        private Form $form,
        private ?CraftFieldInterface $craftField,
        private ?FreeformFieldInterface $freeformField,
        private string $handle,
        private mixed $value,
    ) {}

    public function fields(): array
    {
        return ['integration', 'form', 'craftField', 'freeformField', 'handle', 'value'];
    }

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getCraftField(): ?CraftFieldInterface
    {
        return $this->craftField;
    }

    public function getFreeformField(): ?FreeformFieldInterface
    {
        return $this->freeformField;
    }

    public function getHandle(): string
    {
        return $this->handle;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    public function setValue(mixed $value): self
    {
        $this->value = $value;

        return $this;
    }
}
