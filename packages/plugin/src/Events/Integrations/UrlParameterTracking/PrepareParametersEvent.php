<?php

namespace Solspace\Freeform\Events\Integrations\UrlParameterTracking;

use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}
 * so listeners can alter the tracked URL parameter values.
 *
 * Replaces the legacy `UrlParameterTracking::EVENT_PREPARE_PARAMETERS` Yii event.
 */
class PrepareParametersEvent
{
    public function __construct(
        private array $values,
        private array $trackedParameters,
    ) {}

    public function fields(): array
    {
        return ['values', 'trackedParameters'];
    }

    public function getValues(): array
    {
        return $this->values;
    }

    public function setValues(array $values): self
    {
        $this->values = $values;

        return $this;
    }

    public function set(string $key, mixed $value): self
    {
        $this->values[$key] = $value;

        return $this;
    }

    public function getTrackedParameters(): array
    {
        return $this->trackedParameters;
    }
}
