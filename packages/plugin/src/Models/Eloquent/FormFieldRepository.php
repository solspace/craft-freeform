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
use Solspace\Freeform\Bundles\Persistence\LayoutPersistence;

/**
 * Repository over {@see FormFieldModel}.
 *
 * Rows mirror what `FieldProvider::getRows()` got from `FormFieldRecord::find()->select(['field.*', 'row.uid as
 * rowUid'])->innerJoin(rows)->asArray()` — every field column plus `rowUid`, ordered by `field.order`. Fields
 * whose row is missing (`rowId` NULL) are excluded by the inner join, exactly as before.
 *
 * Writers ({@see upsertByUid} / {@see rowsByFormIdIndexedByUid}) are used by
 * {@see LayoutPersistence} when this flag is on; Yii `rules()` still
 * run on `FormFieldRecord` first.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FIELDS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FormFieldRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FIELDS';

    public const ROW_COLUMNS = [
        'id',
        'uid',
        'formId',
        'type',
        'metadata',
        'rowId',
        'order',
        'dateCreated',
        'dateUpdated',
        'rowUid',
    ];

    /** Columns written / returned by builder persist (no joined `rowUid`). */
    public const WRITE_COLUMNS = [
        'id',
        'uid',
        'formId',
        'type',
        'metadata',
        'rowId',
        'order',
        'dateCreated',
        'dateUpdated',
    ];

    private const ROWS_TABLE = 'freeform_forms_rows';

    private const INT_COLUMNS = ['id', 'formId', 'rowId', 'order'];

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

    public function count(): int
    {
        return FormFieldModel::query()->count();
    }

    /**
     * Fields (with their row UID) in `order` order, optionally for a single form.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(?int $formId = null): array
    {
        $query = $this->joined()->orderBy('field.order');

        if (null !== $formId) {
            $query->where('field.formId', $formId);
        }

        return $this->hydrate($query);
    }

    /**
     * @return null|array<string, mixed>
     */
    public function findRowByUid(string $fieldUid, int $formId): ?array
    {
        $rows = $this->hydrate(
            $this->joined()
                ->where('field.formId', $formId)
                ->where('field.uid', $fieldUid)
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * Existing field rows keyed by uid (builder reconcile; no row join).
     *
     * @return array<string, array<string, mixed>>
     */
    public function rowsByFormIdIndexedByUid(int $formId): array
    {
        $rows = [];
        foreach (
            FormFieldModel::query()
                ->where('formId', $formId)
                ->get(self::WRITE_COLUMNS) as $model
        ) {
            $row = self::toWriteRow($model->getAttributes());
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
        $model = FormFieldModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormFieldModel($attributes);
            $model->uid = $uid;
            $model->save();
        }

        return self::toWriteRow($model->fresh()->getAttributes());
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

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public static function toWriteRow(array $attributes): array
    {
        return RowNormalizer::normalize($attributes, self::WRITE_COLUMNS, self::INT_COLUMNS);
    }

    private function joined(): Builder
    {
        return FormFieldModel::query()
            ->from(FormFieldModel::TABLE.' as field')
            ->join(self::ROWS_TABLE.' as rows', 'rows.id', '=', 'field.rowId')
            ->select(['field.*', 'rows.uid as rowUid'])
        ;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function hydrate(Builder $query): array
    {
        $rows = [];
        foreach ($query->get() as $model) {
            $rows[] = self::toRow($model->getAttributes());
        }

        return $rows;
    }
}
