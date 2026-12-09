<?php

namespace Solspace\Freeform\Events\Notifications;

use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class PrepareTemplateValuesEvent
{
    public function __construct(private array $values) {}

    public function getValues(): array
    {
        return $this->values;
    }

    public function addValue(string $key, $value): self
    {
        $this->values[$key] = $value;

        return $this;
    }

    public function addValues(array $values): self
    {
        foreach ($values as $key => $value) {
            $this->addValue($key, $value);
        }

        return $this;
    }

    public function setValues(array $values): self
    {
        $this->values = $values;

        return $this;
    }
}
