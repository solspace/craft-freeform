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

use Solspace\Freeform\Http\Controllers\Cp\PdfTemplatesPageController;

/**
 * Repository over {@see PdfTemplateModel}.
 *
 * Writers ({@see createRow} / {@see updateRow} / {@see deleteById}) feed
 * {@see PdfTemplatesPageController} when this flag is on.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_PDF_TEMPLATES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class PdfTemplateRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_PDF_TEMPLATES';

    public const ROW_COLUMNS = [
        'id',
        'name',
        'description',
        'fileName',
        'body',
        'advancedTwigFingerprint',
        'sortOrder',
        'dateCreated',
        'dateUpdated',
        'uid',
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
     * @return list<array<string, mixed>>
     */
    public function allRows(): array
    {
        $rows = [];
        foreach (PdfTemplateModel::query()->orderBy('sortOrder')->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * `id` → `name`, ordered by `sortOrder` (notification edit dropdown).
     *
     * @return array<int, string>
     */
    public function namesById(): array
    {
        $names = [];
        foreach (
            PdfTemplateModel::query()
                ->orderBy('sortOrder')
                ->orderBy('id')
                ->get(['id', 'name']) as $model
        ) {
            $names[(int) $model->id] = (string) $model->name;
        }

        return $names;
    }

    /**
     * Index / list columns only (`id`, `name`, `description`, `fileName`).
     *
     * @return list<array<string, mixed>>
     */
    public function indexRows(): array
    {
        $columns = ['id', 'name', 'description', 'fileName', 'sortOrder'];
        $rows = [];
        foreach (PdfTemplateModel::query()->orderBy('sortOrder')->orderBy('id')->get($columns) as $model) {
            $rows[] = RowNormalizer::normalize($model->getAttributes(), $columns, ['id', 'sortOrder']);
        }

        return $rows;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = PdfTemplateModel::query()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes): array
    {
        $model = PdfTemplateModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = PdfTemplateModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = PdfTemplateModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    public function maxSortOrder(): int
    {
        return (int) PdfTemplateModel::query()->max('sortOrder');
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
