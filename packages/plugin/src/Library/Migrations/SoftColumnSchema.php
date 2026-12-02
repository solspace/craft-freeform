<?php

namespace Solspace\Freeform\Library\Migrations;

class SoftColumnSchema
{
    /** @var null|list<string> */
    public ?array $enumValues = null;

    public function __construct(
        public string $name,
        public string $dbType,
        public string $typeName = '',
        public bool $nullable = true,
        public mixed $defaultValue = null,
    ) {
        if (preg_match('/^enum\((.+)\)$/i', $dbType, $matches)) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $matches[1], $enumMatches);
            $this->enumValues = array_map(
                static fn (string $value): string => stripslashes($value),
                $enumMatches[1] ?? []
            );
        }
    }
}
