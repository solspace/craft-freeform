<?php

namespace Solspace\Freeform\Library\Helpers;

class TwigHelper
{
    public static function isFakerValue(mixed $value): bool
    {
        return self::isTwigValue($value) && preg_match('/\bfaker\.\b/', $value);
    }

    public static function isTwigValue($value): bool
    {
        if (!\is_string($value)) {
            return false;
        }

        return preg_match("/({{\\s.*\\s*}}\n?)/", $value);
    }
}
