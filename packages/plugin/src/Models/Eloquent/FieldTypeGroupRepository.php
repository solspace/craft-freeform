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
 * Eloquent repository for {@see FieldTypeGroupModel}.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FIELD_TYPE_GROUPS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FieldTypeGroupRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FIELD_TYPE_GROUPS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'color',
        'label',
        'types',
        'dateCreated',
        'dateUpdated',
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
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes, ?string $uid = null): array
    {
        $model = new FieldTypeGroupModel($attributes);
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
        $model = FieldTypeGroupModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = FieldTypeGroupModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    public function deleteAll(): void
    {
        FieldTypeGroupModel::query()->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allRows(): array
    {
        $rows = [];
        foreach (FieldTypeGroupModel::query()->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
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
