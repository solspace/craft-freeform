<?php

namespace Solspace\Freeform\Events\Bags;

use Solspace\Freeform\Library\Bags\BagInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BagGetEvent}, {@see BagSetEvent} and {@see BagRemoveEvent}.
 * Listeners receive events for every bag; use {@see getBag()} to filter by bag type.
 */
class BagModificationEvent
{
    public function __construct(
        private BagInterface $bag,
        private string $key,
        private mixed $value = null,
    ) {}

    public function fields(): array
    {
        return ['bag', 'key', 'value'];
    }

    public function getBag(): BagInterface
    {
        return $this->bag;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function setKey(string $key): self
    {
        $this->key = $key;

        return $this;
    }

    public function getValue()
    {
        return $this->value;
    }

    public function setValue($value): self
    {
        $this->value = $value;

        return $this;
    }
}
