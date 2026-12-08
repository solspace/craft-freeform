<?php

namespace Solspace\Freeform\Fields\Parameters;

/**
 * @property string $id
 * @property string $fieldIdPrefix
 * @property bool   $useCustomAttributes          Whether to include builder-defined HTML attributes (defaults to true).
 * @property string $locationLabelPosition        Position of Location component labels (before or after inputs).
 * @property bool   $locationSearchLabel          Render the main label inside Location's search wrapper.
 * @property string $repeaterOpinionScaleTemplate Sample template used for an Opinion Scale inside a Repeater.
 */
class Parameters
{
    private array $parameters = [];

    public function __get(string $name)
    {
        return $this->parameters[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->parameters[$name]);
    }

    public function add(string $key, mixed $value): self
    {
        $this->parameters[$key] = $value;

        return $this;
    }
}
