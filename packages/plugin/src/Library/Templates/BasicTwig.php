<?php

namespace Solspace\Freeform\Library\Templates;

final class BasicTwig
{
    private const PREFIX = '{#freeform:basic#}';

    public static function isBasic(?string $source): bool
    {
        return null !== $source && str_contains($source, self::PREFIX);
    }

    public static function editorSource(string $source): string
    {
        return str_replace(self::PREFIX, '', $source);
    }

    public static function mark(string $source): string
    {
        return self::PREFIX.self::editorSource($source);
    }
}
