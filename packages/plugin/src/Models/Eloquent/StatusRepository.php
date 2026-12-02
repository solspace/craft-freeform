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

use Solspace\Freeform\Services\StatusesService;

/**
 * Read repository over {@see StatusModel}.
 *
 * `allRows()` / `findRowBy*()` return the same plain rows `StatusesService::getStatusQuery()` produced (the five
 * selected columns), so `new \Solspace\Freeform\Models\StatusModel($row)` is untouched.
 *
 * Writers ({@see createRow} / {@see updateRow}) are used by {@see StatusesService}
 * when this flag is on; Yii `rules()` still run on `StatusRecord` first.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_STATUSES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class StatusRepository
{
    public const ENV_FLAG = 'FREEFORM_ELOQUENT_STATUSES';

    public const ROW_COLUMNS = [
        'id',
        'name',
        'handle',
        'color',
        'sortOrder',
    ];

    private const INT_COLUMNS = ['id', 'sortOrder'];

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
     * All statuses ordered by `sortOrder` (ties by id).
     *
     * @return array<int, array<string, mixed>>
     */
    public function allRows(): array
    {
        $rows = [];
        foreach (StatusModel::query()->orderBy('sortOrder')->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = StatusModel::query()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowByHandle(string $handle): ?array
    {
        $model = StatusModel::query()->where('handle', $handle)->orderBy('id')->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * Ids ordered by name (as `StatusesService::getAllStatusIds()` did).
     *
     * @return int[]
     */
    public function allIds(): array
    {
        return StatusModel::query()
            ->orderBy('name')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all()
        ;
    }

    /**
     * `MAX(sortOrder)`, 0 when there are no statuses (or all NULL).
     */
    public function maxSortOrder(): int
    {
        return (int) StatusModel::query()->max('sortOrder');
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = StatusModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = StatusModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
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
