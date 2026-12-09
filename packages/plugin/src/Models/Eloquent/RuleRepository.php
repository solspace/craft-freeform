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

use CraftCms\Cms\Shared\BaseModel;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Library\Helpers\StringHelper;

/**
 * Eloquent repository for rules + typed rule rows + conditions.
 *
 * Wired by {@see \Solspace\Freeform\Bundles\Persistence\Rules\*} when this flag is on.
 *
 * Opt-in: Craft 6 AND `FREEFORM_ELOQUENT_RULES` (or the `FREEFORM_ELOQUENT` umbrella).
 */
class RuleRepository
{
    use SharedReadGate;

    public const ENV_FLAG = 'FREEFORM_ELOQUENT_RULES';

    public const RULE_COLUMNS = ['id', 'combinator', 'dateCreated', 'dateUpdated', 'uid'];

    public const CONDITION_COLUMNS = [
        'id',
        'ruleId',
        'fieldId',
        'operator',
        'value',
        'dateCreated',
        'dateUpdated',
        'uid',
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
     * Insert or update the base rule by uid. `$uid` is written directly (not mass-assigned).
     *
     * @return array<string, mixed>
     */
    public function upsertRuleByUid(string $uid, string $combinator): array
    {
        $model = RuleModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill(['combinator' => $combinator])->save();
        } else {
            $model = new RuleModel(['combinator' => $combinator]);
            $model->uid = $uid;
            $model->save();
        }

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::RULE_COLUMNS,
            ['id'],
        );
    }

    /**
     * Upsert a typed rule row that shares the base rule's primary key.
     *
     * @param class-string<BaseModel> $modelClass
     * @param array<string, mixed>    $attributes
     */
    public function upsertTypedRule(string $modelClass, int $ruleId, array $attributes): void
    {
        /** @var BaseModel $model */
        $model = $modelClass::query()->where('id', $ruleId)->first();
        if ($model) {
            $model->fill($attributes)->save();

            return;
        }

        $model = new $modelClass($attributes);
        $model->id = $ruleId;
        $model->save();
    }

    /**
     * Existing condition uids for a rule.
     *
     * @return list<string>
     */
    public function conditionUidsByRuleId(int $ruleId): array
    {
        return RuleConditionModel::query()
            ->where('ruleId', $ruleId)
            ->pluck('uid')
            ->map(static fn ($uid): string => (string) $uid)
            ->values()
            ->all()
        ;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function upsertConditionByUid(string $uid, int $ruleId, array $attributes): array
    {
        $model = RuleConditionModel::query()->where('uid', $uid)->first();
        if ($model) {
            $model->fill(array_merge($attributes, ['ruleId' => $ruleId]))->save();
        } else {
            $model = new RuleConditionModel(array_merge($attributes, ['ruleId' => $ruleId]));
            $model->uid = $uid !== '' ? $uid : StringHelper::UUID();
            $model->save();
        }

        return RowNormalizer::normalize(
            $model->fresh()->getAttributes(),
            self::CONDITION_COLUMNS,
            ['id', 'ruleId', 'fieldId'],
        );
    }

    /**
     * @param list<string> $uids
     */
    public function deleteConditionsByUids(int $ruleId, array $uids): void
    {
        if (!$uids) {
            return;
        }

        RuleConditionModel::query()
            ->where('ruleId', $ruleId)
            ->whereIn('uid', $uids)
            ->delete()
        ;
    }

    /**
     * Deletes base rules by uid (typed rows / conditions follow via FK CASCADE when present).
     *
     * @param list<string> $uids
     */
    public function deleteRulesByUids(array $uids): void
    {
        if (!$uids) {
            return;
        }

        RuleModel::query()->whereIn('uid', $uids)->delete();
    }

    /**
     * Delete a submit-form typed row (and its base rule) by form id.
     */
    public function deleteSubmitFormRuleForForm(int $formId): void
    {
        $ids = DB::table(SubmitFormRuleModel::TABLE)->where('formId', $formId)->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        RuleModel::query()->whereIn('id', $ids->all())->delete();
    }
}
