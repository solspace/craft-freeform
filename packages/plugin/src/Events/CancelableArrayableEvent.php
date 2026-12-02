<?php

namespace Solspace\Freeform\Events;

/**
 * Native cancelable + arrayable event base (no Craft CancelableEvent / Yii Arrayable).
 */
class CancelableArrayableEvent extends CancelableEvent
{
    use ArrayableEventTrait;

    /**
     * @param array $config Ignored; accepted for call sites that passed Yii Event config
     */
    public function __construct(array $config = []) {}

    public function fields(): array
    {
        return ['isValid'];
    }
}
