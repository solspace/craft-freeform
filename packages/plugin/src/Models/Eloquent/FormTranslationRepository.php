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
 * Eloquent repository for {@see FormTranslationModel}.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FORM_TRANSLATIONS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FormTranslationRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FORM_TRANSLATIONS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'siteId',
        'translations',
        'dateCreated',
        'dateUpdated',
    ];

    private const INT_COLUMNS = ['id', 'formId', 'siteId'];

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
        $model = new FormTranslationModel($attributes);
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
        $model = FormTranslationModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = FormTranslationModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rowsByFormIdIndexedBySiteId(int $formId): array
    {
        $rows = [];
        foreach (
            FormTranslationModel::query()
                ->where('formId', $formId)
                ->get(self::ROW_COLUMNS) as $model
        ) {
            $row = self::toRow($model->getAttributes());
            $rows[(int) $row['siteId']] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertByFormAndSite(int $formId, int $siteId, array $attributes): array
    {
        $model = FormTranslationModel::query()
            ->where('formId', $formId)
            ->where('siteId', $siteId)
            ->first()
        ;
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormTranslationModel(array_merge($attributes, [
                'formId' => $formId,
                'siteId' => $siteId,
            ]));
            $model->save();
        }

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteByFormAndSite(int $formId, int $siteId): bool
    {
        $model = FormTranslationModel::query()
            ->where('formId', $formId)
            ->where('siteId', $siteId)
            ->first()
        ;

        return $model ? (bool) $model->delete() : false;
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
