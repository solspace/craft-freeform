<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Fields\Properties\Options\OptionTypeProviderInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned registration event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 *
 * Prefer the typed subclasses so element vs predefined listeners stay distinct.
 */
class RegisterOptionTypesEvent
{
    public function __construct(private array $types) {}

    public function addType(OptionTypeProviderInterface $type): self
    {
        $this->types[] = $type;

        return $this;
    }

    public function getTypes(): array
    {
        return $this->types;
    }
}
