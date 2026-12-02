<?php

namespace Solspace\Freeform\Events\Integrations;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Dispatched for every CRM integration, so listeners must check {@see getIntegration()}.
 */
class PushEvent extends CancelableEvent
{
    public function __construct(
        private IntegrationInterface $integration,
        private string $category,
        private array $values
    ) {}

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getValues(): array
    {
        return $this->values;
    }

    public function setValues(array $values = []): self
    {
        $this->values = $values;

        return $this;
    }

    public function addValue(string $key, mixed $value): self
    {
        $this->values[$key] = $value;

        return $this;
    }
}
