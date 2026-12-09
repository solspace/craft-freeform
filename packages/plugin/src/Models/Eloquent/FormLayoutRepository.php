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
 * Eloquent repository for form layouts + rows.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FORM_LAYOUTS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FormLayoutRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FORM_LAYOUTS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'dateCreated',
        'dateUpdated',
    ];

    public const ROW_ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'layoutId',
        'order',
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
     * @return array<string, array<string, mixed>>
     */
    public function layoutRowsByFormIdIndexedByUid(int $formId): array
    {
        $rows = [];
        foreach (
            FormLayoutModel::query()
                ->where('formId', $formId)
                ->get(self::ROW_COLUMNS) as $model
        ) {
            $row = self::toRow($model->getAttributes());
            $rows[(string) $row['uid']] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertLayoutByUid(string $uid, array $attributes): array
    {
        $model = FormLayoutModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormLayoutModel($attributes);
            $model->uid = $uid;
            $model->save();
        }

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteLayoutByUid(string $uid): bool
    {
        $model = FormLayoutModel::query()->where('uid', $uid)->first();

        return $model ? (bool) $model->delete() : false;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function formRowsByFormIdIndexedByUid(int $formId): array
    {
        $rows = [];
        foreach (
            FormRowModel::query()
                ->where('formId', $formId)
                ->get(self::ROW_ROW_COLUMNS) as $model
        ) {
            $row = RowNormalizer::normalize(
                $model->getAttributes(),
                self::ROW_ROW_COLUMNS,
                ['id', 'formId', 'layoutId', 'order'],
            );
            $rows[(string) $row['uid']] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertFormRowByUid(string $uid, array $attributes): array
    {
        $model = FormRowModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormRowModel($attributes);
            $model->uid = $uid;
            $model->save();
        }

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::ROW_ROW_COLUMNS,
            ['id', 'formId', 'layoutId', 'order'],
        );
    }

    public function deleteFormRowByUid(string $uid): bool
    {
        $model = FormRowModel::query()->where('uid', $uid)->first();

        return $model ? (bool) $model->delete() : false;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public static function toRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, ['id', 'formId']);
    }
}
