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

use Solspace\Freeform\Services\Pro\ExportProfilesService;

/**
 * Repository over {@see ExportProfileModel}.
 *
 * Rows feed `ExportProfilesService::createExportProfile()` — JSON columns stay strings.
 * Writers ({@see createRow} / {@see updateRow}) feed {@see ExportProfilesService}
 * when this flag is on; Yii `rules()` still run on `ExportProfileRecord` first.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_EXPORT_PROFILES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class ExportProfileRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_EXPORT_PROFILES';

    public const ROW_COLUMNS = [
        'id',
        'formId',
        'name',
        'limit',
        'dateRange',
        'rangeStart',
        'rangeEnd',
        'fields',
        'filters',
        'statuses',
        'allowedExportTypes',
        'formatting',
    ];

    private const INT_COLUMNS = ['id', 'formId', 'limit'];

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
        foreach (ExportProfileModel::query()->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = ExportProfileModel::query()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @return array<int, string>
     */
    public function namesById(): array
    {
        $names = [];
        foreach (ExportProfileModel::query()->orderBy('id')->get(['id', 'name']) as $model) {
            $names[(int) $model->id] = (string) $model->name;
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = ExportProfileModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = ExportProfileModel::query()->where('id', $id)->first();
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
