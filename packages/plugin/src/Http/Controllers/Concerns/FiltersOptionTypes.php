<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

/**
 * Shared option-type filtering for native element / predefined option type endpoints.
 */
trait FiltersOptionTypes
{
    /**
     * @template T of object
     *
     * @param list<T>                      $types
     * @param callable(class-string): bool $can   limited-user permission check for a type class
     *
     * @return list<T>
     */
    public static function filterAllowed(array $types, callable $can): array
    {
        $allowed = [];
        foreach ($types as $type) {
            if ($can($type::class)) {
                $allowed[] = $type;
            }
        }

        return $allowed;
    }
}
