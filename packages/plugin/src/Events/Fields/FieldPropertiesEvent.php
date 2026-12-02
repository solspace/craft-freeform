<?php

namespace Solspace\Freeform\Events\Fields;

use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class FieldPropertiesEvent
{
    public function __construct(private FieldInterface $field) {}

    public function fields(): array
    {
        return ['field'];
    }

    public function getField(): FieldInterface
    {
        return $this->field;
    }
}
