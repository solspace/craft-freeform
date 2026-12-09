<?php

namespace Solspace\Freeform\Events;

/**
 * Native arrayable event base (no Yii Event / ArrayableTrait).
 *
 * Subclasses declare exportable keys via {@see fields()}; {@see toArray()}
 * resolves those as declared property names (public, protected, or private).
 */
abstract class ArrayableEvent
{
    use ArrayableEventTrait;

    /**
     * @param array $config Ignored; accepted for call sites that passed Yii Event config
     */
    public function __construct(array $config = []) {}
}
