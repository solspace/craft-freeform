<?php

namespace Solspace\Freeform\Integrations\CRM\Pipedrive;

use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;

final class PipedriveV2Fields
{
    private const STANDARD_FIELDS = [
        'Person' => [
            'name' => 'string',
            'first_name' => 'string',
            'last_name' => 'string',
            'owner_id' => 'int',
            'org_id' => 'int',
            'emails' => 'array',
            'phones' => 'array',
            'visible_to' => 'int',
            'label_ids' => 'array',
            'postal_address' => 'address',
            'notes' => 'string',
            'im' => 'array',
            'birthday' => 'date',
            'job_title' => 'string',
            'marketing_status' => 'string',
        ],
        'Organization' => [
            'name' => 'string',
            'owner_id' => 'int',
            'add_time' => 'datetime',
            'visible_to' => 'int',
            'label_ids' => 'array',
            'address' => 'address',
            'website' => 'string',
            'linkedin' => 'string',
            'industry' => 'int',
            'annual_revenue' => 'int',
            'employee_count' => 'int',
        ],
        'Deal' => [
            'title' => 'string',
            'owner_id' => 'int',
            'person_id' => 'int',
            'org_id' => 'int',
            'pipeline_id' => 'int',
            'stage_id' => 'int',
            'value' => 'double',
            'currency' => 'string',
            'status' => 'string',
            'probability' => 'int',
            'lost_reason' => 'string',
            'visible_to' => 'int',
            'close_time' => 'datetime',
            'won_time' => 'datetime',
            'lost_time' => 'datetime',
            'expected_close_date' => 'date',
            'label_ids' => 'array',
            'channel' => 'int',
            'channel_id' => 'string',
        ],
    ];

    private const STANDARD_ALIASES = [
        'Person' => ['email' => 'emails', 'phone' => 'phones', 'label' => 'label_ids'],
        'Organization' => ['label' => 'label_ids'],
        'Deal' => ['user_id' => 'owner_id', 'label' => 'label_ids'],
    ];

    private const STANDARD_FALLBACKS = [
        'Person' => ['name' => 'Name', 'emails' => 'Email', 'phones' => 'Phone'],
        'Organization' => ['name' => 'Name', 'address' => 'Address'],
        'Deal' => ['title' => 'Title'],
    ];

    private const CUSTOM_TYPES = [
        'varchar' => 'string', 'varchar_auto' => 'string', 'text' => 'string', 'phone' => 'string',
        'int' => 'int', 'user' => 'int', 'org' => 'int', 'people' => 'int', 'double' => 'double',
        'enum' => 'int', 'set' => 'array', 'date' => 'date', 'time' => 'time',
        'monetary' => 'monetary', 'address' => 'address', 'daterange' => 'daterange', 'timerange' => 'timerange',
    ];

    private const CUSTOM_FIELD = '/^([a-f0-9]{40})(?:_(currency|until))?$/D';

    /** @return FieldObject[] */
    public static function define(string $category, array $definitions): array
    {
        $fields = [];
        foreach ($definitions as $field) {
            $code = $field['field_code'] ?? '';
            if (!\is_string($code) || '' === $code) {
                continue;
            }

            $custom = true === ($field['is_custom_field'] ?? false);
            $handle = $custom ? $code : (self::STANDARD_ALIASES[$category][$code] ?? $code);
            $type = $custom
                ? (self::CUSTOM_TYPES[$field['field_type'] ?? ''] ?? null)
                : (self::STANDARD_FIELDS[$category][$handle] ?? null);

            if (!$type) {
                continue;
            }

            $label = $field['field_name'] ?? $handle;
            $options = array_map(static fn (array $option) => [
                'key' => $option['id'],
                'label' => $option['label'],
            ], $field['options'] ?? []);
            $required = \in_array($handle, ['title', 'name'], true) || ($field['required_fields']['enabled'] ?? false);
            $fields[$handle] = new FieldObject($handle, $label, $type, $category, $required, $options);

            $subfield = match ($type) {
                'monetary' => ['currency', 'Currency', FieldObject::TYPE_STRING],
                'daterange' => ['until', 'End Date', FieldObject::TYPE_DATE],
                'timerange' => ['until', 'End Time', FieldObject::TYPE_STRING],
                default => null,
            };

            if (null !== $subfield) {
                [$key, $suffix, $subfieldType] = $subfield;
                $fields[$handle.'_'.$key] = new FieldObject($handle.'_'.$key, $label.' ('.$suffix.')', $subfieldType, $category);
            }
        }

        foreach (self::STANDARD_FALLBACKS[$category] as $handle => $label) {
            $type = self::STANDARD_FIELDS[$category][$handle];
            $fields[$handle] ??= new FieldObject($handle, $label, $type, $category, \in_array($handle, ['title', 'name'], true));
        }

        if ('Deal' === $category) {
            $fields['note'] = new FieldObject('note', 'Note', FieldObject::TYPE_STRING, $category);
        }

        return array_values($fields);
    }

    /** @param FieldObject[] $fields */
    public static function payload(array $values, array $fields): array
    {
        $standard = [];
        $custom = [];
        $components = [];
        foreach ($fields as $field) {
            $handle = $field->getHandle();
            if (!\array_key_exists($handle, $values)) {
                continue;
            }

            $value = $values[$handle];
            if (preg_match(self::CUSTOM_FIELD, $handle, $matches)) {
                $code = $matches[1];
                if (isset($matches[2])) {
                    if (null !== $value && '' !== $value) {
                        $components[$code][$matches[2]] = $value;
                    }

                    continue;
                }

                $custom[$code] = self::format($field, $value, true);

                continue;
            }

            if (null !== $value && '' !== $value && [] !== $value) {
                $standard[$handle] = self::format($field, $value, false);
            }
        }

        foreach ($components as $code => $parts) {
            if (isset($custom[$code]) && \is_array($custom[$code])) {
                $custom[$code] += $parts;
            }
        }

        if ($custom) {
            $standard['custom_fields'] = $custom;
        }

        return $standard;
    }

    private static function format(FieldObject $field, mixed $value, bool $custom): mixed
    {
        if (null === $value || '' === $value || [] === $value) {
            return null;
        }

        $type = $field->getType();

        return match ($type) {
            'int' => self::number($field, $value, true),
            'double' => self::number($field, $value, false),
            'address', 'time', 'daterange', 'timerange' => ['value' => $value],
            'monetary' => ['value' => self::number($field, $value, false)],
            FieldObject::TYPE_ARRAY => $custom || 'label_ids' === $field->getHandle()
                ? self::optionIds($field, $value)
                : self::contactValues($value),
            default => $value,
        };
    }

    private static function number(FieldObject $field, mixed $value, bool $integer): float|int
    {
        if (!is_numeric($value) || ($integer && (float) (int) $value !== (float) $value)) {
            throw new IntegrationException('Pipedrive field '.$field->getHandle().' requires a numeric value');
        }

        return $integer ? (int) $value : (float) $value;
    }

    private static function optionIds(FieldObject $field, mixed $value): ?array
    {
        $values = \is_array($value) ? $value : [$value];
        $ids = [];
        foreach ($values as $entry) {
            foreach (explode(',', (string) $entry) as $id) {
                $id = trim($id);
                if ('' !== $id) {
                    $ids[] = self::number($field, $id, true);
                }
            }
        }

        return $ids ?: null;
    }

    private static function contactValues(mixed $value): array
    {
        $values = [];
        foreach ((array) $value as $entry) {
            $entry = trim((string) $entry);
            if ('' !== $entry) {
                $values[] = ['value' => $entry, 'primary' => [] === $values];
            }
        }

        return $values;
    }
}
