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
 * Read repository over {@see NotificationWrapperModel}.
 *
 * Rows are hydrated into `NotificationWrapperRecord` via `NotificationWrapperRecord::fromRow()` by
 * `NotificationWrappersService`; the record stays the write path (validation + events).
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_WRAPPERS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class NotificationWrapperRepository
{
    public const ENV_FLAG = 'FREEFORM_ELOQUENT_WRAPPERS';

    public const ROW_COLUMNS = [
        'id',
        'name',
        'handle',
        'description',
        'content',
        'allowAdvancedTwig',
        'dateCreated',
        'dateUpdated',
        'uid',
    ];

    private const INT_COLUMNS = ['id'];

    public static function isSupported(): bool
    {
        return EloquentFlags::isSupported();
    }

    public static function isFlagEnabled(): bool
    {
        return EloquentFlags::isFlagEnabled(self::ENV_FLAG);
    }

    public static function isAvailable(): bool
    {
        return self::isSupported() && self::isFlagEnabled();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allRows(): array
    {
        $rows = [];
        foreach (NotificationWrapperModel::query()->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = NotificationWrapperModel::query()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = NotificationWrapperModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = NotificationWrapperModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = NotificationWrapperModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public static function toRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, self::INT_COLUMNS);
    }
}
