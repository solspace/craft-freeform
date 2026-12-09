<?php

namespace Solspace\Freeform\Events\Fields;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 * Prefer listening for transform phase subclasses.
 *
 * @template T of AbstractField
 */
class TransformValueEvent extends CancelableEvent
{
    /**
     * @param T $field
     */
    public function __construct(
        private AbstractField $field,
        private mixed $value,
        private readonly bool $fromSubmission = false,
    ) {}

    /**
     * @return T
     */
    public function getField(): AbstractField
    {
        return $this->field;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    public function isFromSubmission(): bool
    {
        return $this->fromSubmission;
    }

    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }
}
