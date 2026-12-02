<?php

namespace Solspace\Freeform\Library\Activity;

use Illuminate\Support\Facades\DB;

/** Request-local fingerprints only. Neither configurations nor fingerprints enter Activity storage. */
class FormChangeSummary
{
    private const TABLES = [
        'formSettings' => 'freeform_forms',
        'fields' => 'freeform_forms_fields',
        'pages' => 'freeform_forms_pages',
        'notifications' => 'freeform_forms_notifications',
        'integrations' => 'freeform_forms_integrations',
    ];

    private const COLUMNS = [
        'formSettings' => ['uid', 'name', 'handle', 'type'],
        'fields' => ['uid', 'type', 'rowId', 'order'],
        'pages' => ['uid', 'label', 'layoutId', 'order'],
        'notifications' => ['uid', 'class', 'enabled'],
        'integrations' => ['uid', 'integrationId', 'enabled'],
    ];

    public static function capture(?int $formId): array
    {
        $snapshot = [];
        // A failed optional SELECT must not poison an enclosing PostgreSQL transaction.
        if (DB::transactionLevel() > 0) {
            return array_fill_keys(array_keys(self::TABLES), null);
        }
        $metadata = 'pgsql' === DB::getDriverName() ? 'CAST(metadata AS TEXT)' : 'metadata';
        foreach (self::TABLES as $area => $table) {
            if (!$formId) {
                $snapshot[$area] = [];

                continue;
            }

            try {
                $columns = self::COLUMNS[$area];
                // Bound data before it crosses the database connection, including large defaults.
                $select = array_merge($columns, [DB::raw('SUBSTRING('.$metadata.', 1, 4097) as metadata')]);
                $rows = DB::table($table)
                    ->select($select)
                    ->where('formSettings' === $area ? 'id' : 'formId', $formId)
                    ->limit(501)
                    ->get()
                    ->map(static fn ($row) => (array) $row)
                    ->all()
                ;
                $snapshot[$area] = self::fingerprints($rows);
            } catch (\Throwable) {
                $snapshot[$area] = null;
            }
        }

        return $snapshot;
    }

    /** Bound CP-only comparison work, including unusually large field/default configurations. */
    public static function fingerprints(array $rows): ?array
    {
        if (\count($rows) > 500) {
            return null;
        }
        $fingerprints = [];
        $bytes = 0;
        foreach ($rows as $row) {
            $id = (string) ($row['uid'] ?? $row['id'] ?? '');
            foreach (['id', 'uid', 'formId', 'dateCreated', 'dateUpdated', 'createdByUserId', 'updatedByUserId', 'spamBlockCount'] as $key) {
                unset($row[$key]);
            }
            if (\is_string($row['metadata'] ?? null) && \strlen($row['metadata']) > 4096) {
                return null;
            }
            $json = json_encode($row, \JSON_THROW_ON_ERROR);
            $bytes += \strlen($json);
            if (\strlen($json) > 65536 || $bytes > 1048576) {
                return null;
            }
            $fingerprints[$id] = hash('sha256', json_encode(self::canonical($row), \JSON_THROW_ON_ERROR));
        }

        return $fingerprints;
    }

    /** Public output is restricted to numeric change counts; unknown areas are ignored. */
    public static function compare(array $before, array $after): array
    {
        $summary = [];
        foreach (array_keys(self::TABLES) as $area) {
            if (!isset($before[$area], $after[$area])) {
                $summary['summaryIncomplete'] = 1;

                continue;
            }
            $old = $before[$area];
            $new = $after[$area];
            if ('formSettings' === $area) {
                if ($old !== $new) {
                    $summary['formSettingsChanged'] = 1;
                }

                continue;
            }
            $counts = [
                'Added' => \count(array_diff_key($new, $old)),
                'Removed' => \count(array_diff_key($old, $new)),
                'Updated' => \count(array_filter(array_intersect_key($new, $old), static fn ($hash, $id) => $hash !== $old[$id], \ARRAY_FILTER_USE_BOTH)),
            ];
            foreach ($counts as $kind => $count) {
                if ($count) {
                    $summary[$area.$kind] = $count;
                }
            }
        }

        return $summary;
    }

    private static function canonical(mixed $value): mixed
    {
        if (\is_string($value) && (str_starts_with($value, '{') || str_starts_with($value, '['))) {
            $decoded = json_decode($value, true);
            if (\is_array($decoded)) {
                $value = $decoded;
            }
        }
        if (\is_array($value)) {
            if (array_keys($value) !== array_keys(array_values($value))) {
                ksort($value);
            }

            return array_map([self::class, 'canonical'], $value);
        }

        return $value;
    }
}
