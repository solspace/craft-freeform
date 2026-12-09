<?php

namespace Solspace\Freeform\Bundles\Persistence\Rules;

use CraftCms\Cms\Shared\BaseModel;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Models\Eloquent\RuleRepository;
use Solspace\Freeform\Records\Rules\RuleRecord;

/**
 * Shared flag-gated Eloquent writers for builder rule persistences.
 */
final class RulesEloquentWriter
{
    public function __construct(private readonly RuleRepository $repository = new RuleRepository()) {}

    /**
     * @return array{id: int, uid: string, combinator: string}
     */
    public function saveBaseRule(RuleRecord $rule): array
    {
        $row = $this->repository->upsertRuleByUid((string) $rule->uid, (string) $rule->combinator);
        RuleRecord::hydrateFromRow($rule, $row);

        return $row;
    }

    /**
     * @param class-string<BaseModel> $modelClass
     * @param array<string, mixed>    $attributes
     */
    public function saveTypedRule(string $modelClass, int $ruleId, array $attributes, Record $record): void
    {
        $this->repository->upsertTypedRule($modelClass, $ruleId, $attributes);
        $record->id = $ruleId;
        foreach ($attributes as $key => $value) {
            $record->{$key} = $value;
        }
    }

    /**
     * @param list<object>                    $conditions
     * @param callable(string): (null|object) $resolveField returns an object with `id`
     */
    public function syncConditions(int $ruleId, array $conditions, callable $resolveField): void
    {
        $existingUids = $this->repository->conditionUidsByRuleId($ruleId);
        $usedUids = [];

        foreach ($conditions as $condition) {
            $field = $resolveField($condition->field ?? '');
            if (!$field) {
                continue;
            }

            $uid = (string) ($condition->uid ?? '');
            if ('' === $uid) {
                $uid = StringHelper::UUID();
            }

            $this->repository->upsertConditionByUid($uid, $ruleId, [
                'fieldId' => (int) $field->id,
                'operator' => (string) $condition->operator,
                'value' => $condition->value ?? null,
            ]);
            $usedUids[] = $uid;
        }

        $removable = array_diff($existingUids, $usedUids);
        if ($removable) {
            $this->repository->deleteConditionsByUids($ruleId, array_values($removable));
        }
    }

    /**
     * @param list<string> $uids
     */
    public function deleteRules(array $uids): void
    {
        $this->repository->deleteRulesByUids($uids);
    }

    public function deleteSubmitFormRuleForForm(int $formId): void
    {
        $this->repository->deleteSubmitFormRuleForForm($formId);
    }
}
