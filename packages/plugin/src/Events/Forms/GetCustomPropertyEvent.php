<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class GetCustomPropertyEvent
{
    private bool $isSet = false;

    private mixed $value = null;

    public function __construct(
        private Form $form,
        private string $key,
    ) {}

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getIsSet(): bool
    {
        return $this->isSet;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    public function setValue(mixed $value): void
    {
        $this->isSet = true;
        $this->value = $value;
    }
}
