<?php

namespace Solspace\Freeform\Events\Controllers;

use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class ConfigureCORSEvent
{
    public function __construct(private array $headers) {}

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function add(string $key, mixed $value): self
    {
        $this->headers[$key] = $value;

        return $this;
    }

    public function remove(string $key): self
    {
        unset($this->headers[$key]);

        return $this;
    }

    public function setHeaders(array $headers): self
    {
        $this->headers = $headers;

        return $this;
    }
}
