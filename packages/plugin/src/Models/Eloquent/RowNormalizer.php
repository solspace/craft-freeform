<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Models\Eloquent;

/**
 * Shared, framework-free mapping from raw Eloquent attributes to the legacy Yii row arrays the services
 * already consume. Pure — safe on Craft 5 and in unit tests without a database.
 */
final class RowNormalizer
{
    /**
     * Keeps only `$columns` (in that order; missing ones become null), casts `$intColumns` to int and
     * `$boolColumns` to bool, and formats date objects as raw DB strings (`Y-m-d H:i:s`).
     *
     * @param array<string, mixed> $attributes
     * @param string[]             $columns
     * @param string[]             $intColumns
     * @param string[]             $boolColumns
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $attributes, array $columns, array $intColumns = [], array $boolColumns = []): array
    {
        $row = [];
        foreach ($columns as $column) {
            $value = $attributes[$column] ?? null;

            if (null !== $value) {
                if (\in_array($column, $intColumns, true)) {
                    $value = (int) $value;
                } elseif (\in_array($column, $boolColumns, true)) {
                    $value = (bool) $value;
                }
            }

            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }

            $row[$column] = $value;
        }

        return $row;
    }
}
