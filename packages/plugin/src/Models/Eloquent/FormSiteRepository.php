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
 * Eloquent repository for {@see FormSiteModel}.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FORM_SITES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FormSiteRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FORM_SITES';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'siteId',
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
        $model = new FormSiteModel($attributes);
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
        $model = FormSiteModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
    }

    public function deleteById(int $id): bool
    {
        $model = FormSiteModel::query()->where('id', $id)->first();
        if (!$model) {
            return false;
        }

        return (bool) $model->delete();
    }

    /**
     * @return list<int>
     */
    public function siteIdsForForm(int $formId): array
    {
        return FormSiteModel::query()
            ->where('formId', $formId)
            ->pluck('siteId')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all()
        ;
    }

    public function deleteWhereFormAndSiteNotIn(int $formId, array $siteIds): void
    {
        $q = FormSiteModel::query()->where('formId', $formId);
        if ($siteIds) {
            $q->whereNotIn('siteId', $siteIds);
        }
        $q->delete();
    }

    public function createForFormSite(int $formId, int $siteId): array
    {
        $model = new FormSiteModel(['formId' => $formId, 'siteId' => $siteId]);
        $model->save();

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
