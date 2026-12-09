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
 * Eloquent repository for A/B tests + variants.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_AB_TESTS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class AbTestRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_AB_TESTS';

    public const ROW_COLUMNS = [
        'id',
        'name',
        'handle',
        'description',
        'startDate',
        'endDate',
        'dateCreated',
        'dateUpdated',
        'uid',
    ];

    public const VARIANT_COLUMNS = [
        'id',
        'abTestId',
        'formId',
        'weight',
        'dateCreated',
        'dateUpdated',
        'uid',
    ];

    public const STATISTICS_COLUMNS = [
        'id',
        'uid',
        'abTestId',
        'abVariantId',
        'formId',
        'sessionId',
        'status',
        'lastError',
        'lastField',
        'dateCreated',
        'dateUpdated',
    ];

    public const ASSIGNMENT_COLUMNS = [
        'id',
        'uid',
        'userId',
        'abTestId',
        'abVariantId',
        'dateCreated',
        'dateUpdated',
    ];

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
    public function createRow(array $attributes): array
    {
        $model = AbTestModel::create($attributes);

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateRow(int $id, array $attributes): ?array
    {
        $model = AbTestModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = AbTestModel::query()->where('id', $id)->first();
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
    public function createVariantRow(array $attributes): array
    {
        $model = AbTestVariantModel::create($attributes);

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::VARIANT_COLUMNS,
            ['id', 'abTestId', 'formId', 'weight'],
        );
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateVariantRow(int $id, array $attributes): ?array
    {
        $model = AbTestVariantModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::VARIANT_COLUMNS,
            ['id', 'abTestId', 'formId', 'weight'],
        );
    }

    /**
     * @param list<int> $ids
     */
    public function deleteVariantsByIds(array $ids): void
    {
        if (!$ids) {
            return;
        }

        AbTestVariantModel::query()->whereIn('id', $ids)->delete();
    }

    /**
     * @return list<int>
     */
    public function variantIdsForTest(int $abTestId): array
    {
        return AbTestVariantModel::query()
            ->where('abTestId', $abTestId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all()
        ;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createStatisticsRow(array $attributes): array
    {
        $model = AbTestStatisticsModel::create($attributes);

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::STATISTICS_COLUMNS,
            ['id', 'abTestId', 'abVariantId', 'formId'],
        );
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return null|array<string, mixed>
     */
    public function updateStatisticsRow(int $id, array $attributes): ?array
    {
        $model = AbTestStatisticsModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::STATISTICS_COLUMNS,
            ['id', 'abTestId', 'abVariantId', 'formId'],
        );
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createAssignmentRow(array $attributes): array
    {
        $model = AbTestAssignmentModel::create($attributes);

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::ASSIGNMENT_COLUMNS,
            ['id', 'userId', 'abTestId', 'abVariantId'],
        );
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public static function toRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, ['id']);
    }
}
