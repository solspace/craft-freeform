<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

/**
 * Parses comma-separated `ids` query values (legacy: `explode(',', $request->get('ids'))`).
 */
trait ParsesIdList
{
    /**
     * @return null|list<string> null when empty (element queries then match all)
     */
    public static function parseIdList(mixed $value): ?array
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        return explode(',', $value);
    }
}
