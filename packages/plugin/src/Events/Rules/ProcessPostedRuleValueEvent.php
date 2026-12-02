<?php

namespace Solspace\Freeform\Events\Rules;

use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class ProcessPostedRuleValueEvent
{
    private mixed $value;

    public function __construct(private FieldInterface $field)
    {
        $this->value = $field->getValue();
    }

    public function getField(): FieldInterface
    {
        return $this->field;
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
