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

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Bundles\Persistence\FormPersistence;
use Solspace\Freeform\Records\FormRecord;

/**
 * Thin repository over {@see FormModel}.
 *
 * Every method returns the **same plain row arrays** the Yii `craft\db\Query` in `FormsService::getFormQuery()`
 * produces (raw DB values, camelCase keys, `metadata` still a JSON string), so `FormsService::createForm()`
 * and every `Form` consumer stay untouched.
 *
 * Writers ({@see createRow} / {@see updateRow} / {@see upsertByUid}) are used by
 * {@see FormPersistence} when this flag is on; Yii `rules()` still run
 * on `FormRecord` first.
 *
 * Opt-in: the Eloquent path only runs on Craft 6 AND when `FREEFORM_ELOQUENT_FORMS` (or the `FREEFORM_ELOQUENT`
 * umbrella, see {@see EloquentFlags}) is truthy.
 * Site-scoped lookups are not handled here (they join `freeform_forms_sites` / `sites`); callers fall back
 * to the Yii query for those.
 */
class FormRepository
{
    use SharedReadGate;

    /** Env flag that turns the Eloquent read/write path on. Off by default. */
    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FORMS';

    /**
     * Columns FormsService hands to the Form constructor (same shape as `FormsService::getFormQuery()`).
     * Kept here (not on {@see FormModel}) so the pure row mapping loads on Craft 5 too.
     */
    public const ROW_COLUMNS = [
        'uid',
        'id',
        'type',
        'name',
        'handle',
        'metadata',
        'returnUrlAllowedOrigins',
        'legacyReturnUrlSource',
        'allowAdvancedReturnUrlTwig',
        'allowAdvancedSaveRedirectTwig',
        'advancedPostForwardingIntegrationId',
        'advancedPostForwardingUrlHash',
        'spamBlockCount',
        'createdByUserId',
        'dateCreated',
        'updatedByUserId',
        'dateUpdated',
        'dateArchived',
    ];

    private const INT_COLUMNS = ['id', 'spamBlockCount', 'createdByUserId', 'updatedByUserId'];

    /**
     * Eloquent + Craft 6's BaseModel are present (false on Craft 5, where loading {@see FormModel} would fatal).
     */
    public static function isSupported(): bool
    {
        return EloquentFlags::isSupported();
    }

    /**
     * `FREEFORM_ELOQUENT_FORMS`, or the `FREEFORM_ELOQUENT` umbrella when the sibling flag is unset.
     */
    public static function isFlagEnabled(): bool
    {
        return EloquentFlags::isFlagEnabled(self::ENV_FLAG);
    }

    public static function isAvailable(): bool
    {
        return self::isSupported() && self::isFlagEnabled();
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowById(int $id): ?array
    {
        $model = $this->visibleQuery()->where('id', $id)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowByHandle(string $handle): ?array
    {
        $model = $this->visibleQuery()->where('handle', $handle)->first(self::ROW_COLUMNS);

        return $model ? self::toRow($model->getAttributes()) : null;
    }

    /**
     * Rows in DB `order` order, optionally without archived forms.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allRows(bool $excludeArchived = false): array
    {
        $query = $this->visibleQuery()->orderBy('order');
        if ($excludeArchived) {
            $query->whereNull('dateArchived');
        }

        $rows = [];
        foreach ($query->get(self::ROW_COLUMNS) as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }

    /**
     * Insert one form. `$attributes` are fillable columns; `metadata` must already be a JSON string when
     * non-null. `$uid` is written directly when provided (builder-supplied, not mass-assigned).
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function createRow(array $attributes, ?string $uid = null): array
    {
        $model = new FormModel($attributes);
        if (null !== $uid && '' !== $uid) {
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
        $model = FormModel::query()->where('id', $id)->first();
        if (!$model) {
            return null;
        }

        $model->fill($attributes)->save();

        return self::toRow($model->fresh()->getAttributes());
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
        $model = FormModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormModel($attributes);
            $model->uid = $uid;
            $model->save();
        }

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * Normalises raw model attributes to the legacy Yii row shape: only the {@see self::ROW_COLUMNS},
     * ints as ints (PDO may hand back strings depending on the driver), dates left as raw DB strings.
     *
     * Pure — safe to unit test without a database.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public static function toRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::ROW_COLUMNS, self::INT_COLUMNS);
    }

    private function visibleQuery(): Builder
    {
        $query = FormModel::query();
        if (Schema::hasColumn(FormRecord::TABLE_STD, 'dateTrashed')) {
            $query->whereNull('dateTrashed');
        }

        return $query;
    }
}
