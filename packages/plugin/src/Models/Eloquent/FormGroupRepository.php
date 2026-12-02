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

use Solspace\Freeform\Http\Controllers\Api\FormGroupsMutationsController;

/**
 * Repository over {@see FormGroupModel} / {@see FormGroupEntryModel}.
 *
 * `groupsForSite()` returns exactly what `FormGroupsService::getAllFormGroupsBySiteId()` built from its two Yii
 * queries: group rows (`id, siteId, label, uid, order, dateCreated, dateUpdated`) ordered by `order`, plus a
 * `formIds` list on every group that has entries (a group without entries has **no** `formIds` key, as before).
 * Writers feed {@see FormGroupsMutationsController} when this flag is on.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_FORM_GROUPS` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class FormGroupRepository
{
    public const ENV_FLAG = 'FREEFORM_ELOQUENT_FORM_GROUPS';

    public const ROW_COLUMNS = [
        'id',
        'siteId',
        'label',
        'uid',
        'order',
        'dateCreated',
        'dateUpdated',
    ];

    private const INT_COLUMNS = ['id', 'siteId', 'order'];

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
    public function groupsForSite(int $siteId): array
    {
        $groups = [];
        foreach (FormGroupModel::query()->where('siteId', $siteId)->orderBy('order')->orderBy('id')->get(self::ROW_COLUMNS) as $model) {
            $row = self::toRow($model->getAttributes());
            $groups[$row['id']] = $row;
        }

        if ($groups) {
            $entries = FormGroupEntryModel::query()
                ->whereIn('groupId', array_keys($groups))
                ->orderBy('id')
                ->get(['groupId', 'formId'])
            ;

            foreach ($entries as $entry) {
                $groups[(int) $entry->getAttribute('groupId')]['formIds'][] = (int) $entry->getAttribute('formId');
            }
        }

        return array_values($groups);
    }

    /**
     * Insert or update a group by uid + siteId. `$uid` is written directly (not mass-assigned).
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertGroupByUid(string $uid, int $siteId, array $attributes): array
    {
        $model = FormGroupModel::query()->where('uid', $uid)->where('siteId', $siteId)->first();
        if ($model) {
            $model->fill($attributes)->save();
        } else {
            $model = new FormGroupModel($attributes);
            $model->uid = $uid;
            $model->siteId = $siteId;
            $model->save();
        }

        return self::toRow($model->fresh()->getAttributes());
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertEntry(int $groupId, int $formId, array $attributes): array
    {
        $model = FormGroupEntryModel::query()
            ->where('groupId', $groupId)
            ->where('formId', $formId)
            ->first()
        ;
        if ($model) {
            $model->fill(array_merge($attributes, ['groupId' => $groupId, 'formId' => $formId]))->save();
        } else {
            $model = FormGroupEntryModel::create(array_merge($attributes, [
                'groupId' => $groupId,
                'formId' => $formId,
            ]));
        }

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            ['id', 'groupId', 'formId', 'order', 'dateCreated', 'dateUpdated', 'uid'],
            ['id', 'groupId', 'formId', 'order'],
        );
    }

    public function deleteGroupsForSite(int $siteId): void
    {
        $groupIds = FormGroupModel::query()->where('siteId', $siteId)->pluck('id');
        if ($groupIds->isNotEmpty()) {
            FormGroupEntryModel::query()->whereIn('groupId', $groupIds->all())->delete();
        }
        FormGroupModel::query()->where('siteId', $siteId)->delete();
    }

    /**
     * @param list<int> $keepIds
     */
    public function deleteGroupsExcept(int $siteId, array $keepIds): void
    {
        $query = FormGroupModel::query()->where('siteId', $siteId);
        if ($keepIds) {
            $query->whereNotIn('id', $keepIds);
        }
        $query->delete();
    }

    /**
     * @param list<int> $groupIds
     * @param list<int> $keepIds
     */
    public function deleteEntriesExcept(array $groupIds, array $keepIds): void
    {
        if (!$groupIds) {
            return;
        }

        $query = FormGroupEntryModel::query()->whereIn('groupId', $groupIds);
        if ($keepIds) {
            $query->whereNotIn('id', $keepIds);
        }
        $query->delete();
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
