<?php

namespace Solspace\Freeform\Events\Integrations\CrmIntegrations;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Fields\FieldInterface as FreeformFieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listeners receive every API integration value, so they must check {@see getIntegration()}.
 */
class ProcessValueEvent extends CancelableEvent
{
    /**
     * Set to true by a listener that fully converted the value, so that shared/generic
     * processors can skip it.
     */
    public bool $handled = false;

    public function __construct(
        private IntegrationInterface $integration,
        private Form $form,
        private FieldObject $integrationField,
        private ?FreeformFieldInterface $freeformField,
        private mixed $value,
    ) {}

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getIntegrationField(): FieldObject
    {
        return $this->integrationField;
    }

    public function getFreeformField(): ?FreeformFieldInterface
    {
        return $this->freeformField;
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
