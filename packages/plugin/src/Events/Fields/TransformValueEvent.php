<?php

namespace Solspace\Freeform\Events\Fields;

use craft\events\CancelableEvent;
use Solspace\Freeform\Fields\AbstractField;

/**
 * @template T of AbstractField
 */
class TransformValueEvent extends CancelableEvent
{
    /** @var AbstractField */
    private $field;

    /** @var mixed */
    private $value;

    private bool $fromSubmission;

    /**
     * @param T     $field
     * @param mixed $value
     */
    public function __construct(AbstractField $field, $value, bool $fromSubmission = false)
    {
        $this->field = $field;
        $this->value = $value;
        $this->fromSubmission = $fromSubmission;
    }

    /**
     * @return T
     */
    public function getField(): AbstractField
    {
        return $this->field;
    }

    public function getValue()
    {
        return $this->value;
    }

    public function isFromSubmission(): bool
    {
        return $this->fromSubmission;
    }

    public function setValue($value): void
    {
        $this->value = $value;
    }
}
