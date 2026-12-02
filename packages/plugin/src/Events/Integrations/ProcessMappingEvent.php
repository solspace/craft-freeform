<?php

namespace Solspace\Freeform\Events\Integrations;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Dispatched as {@see BeforeProcessMappingEvent} and {@see AfterProcessMappingEvent}.
 */
class ProcessMappingEvent extends CancelableEvent
{
    public function __construct(
        private IntegrationInterface $integration,
        private Form $form,
        private array $fields,
        private array $mappedValues = [],
    ) {}

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getFields(): array
    {
        return $this->fields;
    }

    public function getMappedValues(): array
    {
        return $this->mappedValues;
    }

    public function setFields(array $fields): self
    {
        $this->fields = $fields;

        return $this;
    }

    public function setMappedValues(array $mappedValues): self
    {
        $this->mappedValues = $mappedValues;

        return $this;
    }
}
