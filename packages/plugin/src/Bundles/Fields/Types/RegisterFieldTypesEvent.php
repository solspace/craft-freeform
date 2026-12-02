<?php

namespace Solspace\Freeform\Bundles\Fields\Types;

use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Interfaces\ExtraFieldInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned registration event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class RegisterFieldTypesEvent
{
    private array $types = [];

    public function getTypes(): array
    {
        return $this->types;
    }

    public function addType(string ...$classes): self
    {
        foreach ($classes as $class) {
            $reflection = new \ReflectionClass($class);

            if (
                $reflection->implementsInterface(ExtraFieldInterface::class)
                && !Freeform::getInstance()->isPro()
            ) {
                continue;
            }

            if (
                $reflection->implementsInterface(FieldInterface::class)
                && !\in_array($class, $this->types, true)
            ) {
                $this->types[] = $class;
            }
        }

        return $this;
    }

    public function addBuiltInType(string ...$classes): void
    {
        $existingTypes = $this->types;
        $this->types = [];

        $this->addType(...$classes);

        $this->types = array_merge($this->types, $existingTypes);
    }
}
