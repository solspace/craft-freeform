<?php

namespace Solspace\Freeform\Library\Migrations;

/**
 * ColumnSchemaBuilder import removed — typed as object.
 * Install still builds Yii builders at runtime via Migration helpers until Blueprint rewrite.
 */
class Field implements \Stringable
{
    private string $name;

    private object $definition;

    public function __construct(string $name, object $definition)
    {
        $this->name = $name;
        $this->definition = $definition;
    }

    public function __toString(): string
    {
        return $this->getName();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDefinition(): object
    {
        return $this->definition;
    }
}
