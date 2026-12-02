<?php

namespace Solspace\Freeform\Bundles\Persistence\Rules;

use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\ButtonRuleModel;
use Solspace\Freeform\Models\Eloquent\RuleRepository;
use Solspace\Freeform\Records\Rules\ButtonRuleRecord;
use Solspace\Freeform\Records\Rules\RuleConditionRecord;
use Solspace\Freeform\Records\Rules\RuleRecord;

class ButtonRulesPersistence extends FeatureBundle
{
    public function __construct()
    {
        app(FreeformDispatcher::class)->listen(UpsertPersistFormEvent::class, [$this, 'handleRuleSave']);
    }

    public static function getPriority(): int
    {
        return 500;
    }

    public function handleRuleSave(PersistFormEvent $event): void
    {
        $form = $event->getForm();
        if (!$form) {
            return;
        }

        $payload = $event->getPayload()->rules->buttons ?? null;
        if (null === $payload) {
            return;
        }

        if (RuleRepository::isAvailable()) {
            $this->persistViaEloquent($event, $payload);

            return;
        }

        $this->persistViaActiveRecord($event, $payload);
    }

    /**
     * @param list<object> $payload
     */
    private function persistViaEloquent(PersistFormEvent $event, array $payload): void
    {
        $writer = new RulesEloquentWriter();
        $existingRules = $this->getExistingRules((int) $event->getForm()->getId());
        $usedRuleUids = [];

        foreach ($payload as $data) {
            $button = $data->button;
            $page = $event->getPageRecord($data->page);
            if (!$page) {
                continue;
            }

            if (isset($existingRules[$data->uid])) {
                $record = $existingRules[$data->uid];
                $rule = $record->rule;
            } else {
                $rule = new RuleRecord();
                $rule->uid = $data->uid;
                $record = new ButtonRuleRecord();
            }

            $rule->combinator = $data->combinator;
            $writer->saveBaseRule($rule);
            $writer->saveTypedRule(ButtonRuleModel::class, (int) $rule->id, [
                'pageId' => (int) $page->id,
                'button' => $button,
                'display' => $data->display,
            ], $record);

            $usedRuleUids[] = $rule->uid;
            $writer->syncConditions(
                (int) $rule->id,
                $data->conditions ?? [],
                static fn (string $fieldUid) => $event->getFieldRecord($fieldUid),
            );
        }

        $removableRuleUids = array_diff(array_keys($existingRules), $usedRuleUids);
        if ($removableRuleUids) {
            $writer->deleteRules(array_values($removableRuleUids));
        }
    }

    /**
     * @param list<object> $payload
     */
    private function persistViaActiveRecord(PersistFormEvent $event, array $payload): void
    {
        $existingRules = $this->getExistingRules((int) $event->getForm()->getId());
        $usedRuleUids = [];
        foreach ($payload as $data) {
            $button = $data->button;
            $page = $event->getPageRecord($data->page);
            if (!$page) {
                continue;
            }

            if (isset($existingRules[$data->uid])) {
                $record = $existingRules[$data->uid];
                $rule = $record->rule;
            } else {
                $rule = new RuleRecord();
                $rule->uid = $data->uid;

                $record = new ButtonRuleRecord();
            }

            $rule->combinator = $data->combinator;
            $rule->save();

            $record->id = $rule->id;
            $record->pageId = $page->id;
            $record->button = $button;
            $record->display = $data->display;
            $record->save();

            $usedRuleUids[] = $rule->uid;

            $existingConditions = $rule
                ->getConditions()
                ->indexBy('uid')
                ->all()
            ;

            $usedConditionUids = [];
            foreach ($data->conditions as $condition) {
                $conditionField = $event->getFieldRecord($condition->field);
                if (!$conditionField) {
                    continue;
                }

                $conditionRecord = $existingConditions[$condition->uid] ?? null;
                if (null === $conditionRecord) {
                    $conditionRecord = new RuleConditionRecord();
                    $conditionRecord->ruleId = $rule->id;
                }

                $conditionRecord->fieldId = $conditionField->id;
                $conditionRecord->operator = $condition->operator;
                $conditionRecord->value = $condition->value;
                $conditionRecord->save();

                $usedConditionUids[] = $conditionRecord->uid;
            }

            $removableConditionUids = array_diff(array_keys($existingConditions), $usedConditionUids);
            if ($removableConditionUids) {
                RuleConditionRecord::deleteAll(['uid' => $removableConditionUids, 'ruleId' => $rule->id]);
            }
        }

        $removableRuleUids = array_diff(array_keys($existingRules), $usedRuleUids);
        if ($removableRuleUids) {
            RuleRecord::deleteAll(['uid' => $removableRuleUids]);
        }
    }

    /**
     * @return ButtonRuleRecord[]
     */
    private function getExistingRules(int $formId): array
    {
        return ButtonRuleRecord::getExistingRules($formId);
    }
}
