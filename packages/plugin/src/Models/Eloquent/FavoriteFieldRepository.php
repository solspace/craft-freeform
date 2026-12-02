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

use Solspace\Freeform\Http\Controllers\Api\Fields\FieldFavoritesController;

/**
 * Repository over {@see FavoriteFieldModel}.
 *
 * Rows carry every column; `metadata` stays a JSON string (decoded by `FavoritesProvider`).
 * Writers ({@see createRow} / {@see updateRow} / {@see deleteById}) feed
 * {@see FieldFavoritesController} when this flag is on.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FAVORITES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FavoriteFieldRepository
{
    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FAVORITES';

    public const ROW_COLUMNS = [
        'id',
        'userId',
        'label',
        'type',
        'metadata',
        'dateCreated',
        'dateUpdated',
        'uid',
    ];

    private const INT_COLUMNS = ['id', 'userId'];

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
        foreach (FavoriteFieldModel::query()->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    public function count(): int
    {
        return FavoriteFieldModel::query()->count();
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = FavoriteFieldModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = FavoriteFieldModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = FavoriteFieldModel::query()->where('id', $id)->first();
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
