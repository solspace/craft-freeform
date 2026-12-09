<?php

namespace Solspace\Freeform\Library\Migrations;

class SoftTableSchema
{
    /**
     * @param array<string, SoftColumnSchema> $columns
     */
    public function __construct(
        public string $name,
        public array $columns = [],
    ) {}

    public function getColumn(string $name): ?SoftColumnSchema
    {
        return $this->columns[$name] ?? null;
    }
}
