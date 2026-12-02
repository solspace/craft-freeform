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
 * Eloquent repository for {@see ExportSettingModel}.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_EXPORT_SETTINGS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class ExportSettingRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_EXPORT_SETTINGS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'userId',
        'setting',
        'formatting',
        'dateCreated',
        'dateUpdated',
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
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes, ?string $uid = null): array
    {
        $model = new ExportSettingModel($attributes);
        if (null !== $uid) {
            $model->uid = $uid;
        }
        $model->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = ExportSettingModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = ExportSettingModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowByUserId(int $userId): ?array
    {
        $model = ExportSettingModel::query()->where('userId', $userId)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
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
