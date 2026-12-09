<?php

namespace Solspace\Freeform\Events\Submissions;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class ProcessFieldValueEvent extends CancelableEvent
{
    public function __construct(
        private FieldInterface $field,
        private mixed $value,
    ) {}

    public function getField(): FieldInterface
    {
        return $this->field;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }
}
