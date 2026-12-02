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

use Solspace\Freeform\Bundles\Persistence\LayoutPersistence;

/**
 * Eloquent repository for {@see FormPageModel}.
 *
 * Builder persist ({@see LayoutPersistence}) is the first wired
 * writer. Other call sites still use ActiveRecord until converted.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FORM_PAGES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FormPageRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FORM_PAGES';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'layoutId',
        'label',
        'order',
        'metadata',
        'dateCreated',
        'dateUpdated',
    ];

    private const INT_COLUMNS = ['id', 'formId', 'layoutId', 'order'];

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
     * Existing page rows keyed by uid (builder reconcile).
     *
     * @return array<string, array<string, mixed>>
     */
    public function rowsByFormIdIndexedByUid(int $formId): array
    {
        $rows = [];
        foreach (
            FormPageModel::query()
                ->where('formId', $formId)
                ->get(self::ROW_COLUMNS) as $model
        ) {
            $row = self::toRow($model->getAttributes());
            $rows[(string) $row['uid']] = $row;
        }

        return $rows;
    }

    /**
     * Insert or update by uid. `$attributes` are fillable columns; `metadata` must already be a JSON string
     * when non-null. `$uid` is written directly (not mass-assigned).
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertByUid(string $uid, array $attributes): array
    {
        $model = FormPageModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormPageModel($attributes);
            $model->uid = $uid;
            $model->save();
        }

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
