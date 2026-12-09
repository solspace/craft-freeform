<?php

namespace Solspace\Freeform\Bundles\Persistence\Rules;

use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\RuleRepository;
use Solspace\Freeform\Models\Eloquent\SubmitFormRuleModel;
use Solspace\Freeform\Records\Rules\RuleConditionRecord;
use Solspace\Freeform\Records\Rules\RuleRecord;
use Solspace\Freeform\Records\Rules\SubmitFormRuleRecord;

class SubmitFormRulesPersistence extends FeatureBundle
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

        $payload = $event->getPayload()->rules->submitForm ?? null;

        if (RuleRepository::isAvailable()) {
            $this->persistViaEloquent($event, $payload);

            return;
        }

        $this->persistViaActiveRecord($event, $payload);
    }

    private function persistViaEloquent(PersistFormEvent $event, mixed $payload): void
    {
        $writer = new RulesEloquentWriter();
        $formId = (int) $event->getForm()->getId();
        $record = $this->getExistingRule($formId);

        if (!$payload) {
            if ($record) {
                $writer->deleteSubmitFormRuleForForm($formId);
            }

            return;
        }

        if (!$record) {
            $record = new SubmitFormRuleRecord();
            $record->formId = $formId;

            $rule = new RuleRecord();
            $rule->uid = $payload->uid;
        } else {
            $rule = $record->rule;
        }

        $rule->combinator = $payload->combinator;
        $writer->saveBaseRule($rule);
        $writer->saveTypedRule(SubmitFormRuleModel::class, (int) $rule->id, [
            'formId' => $formId,
        ], $record);

        $writer->syncConditions(
            (int) $rule->id,
            $payload->conditions ?? [],
            static fn (string $fieldUid) => $event->getFieldRecord($fieldUid),
        );
    }

    private function persistViaActiveRecord(PersistFormEvent $event, mixed $payload): void
    {
        $form = $event->getForm();
        $record = $this->getExistingRule((int) $form->getId());
        if (!$payload) {
            if ($record) {
                $record->delete();

                return;
            }
        }

        if (!$record && !$payload) {
            return;
        }

        if (!$record) {
            $record = new SubmitFormRuleRecord();
            $record->formId = $form->getId();

            $rule = new RuleRecord();
            $rule->uid = $payload->uid;
        } else {
            $rule = $record->rule;
        }

        $rule->combinator = $payload->combinator;
        $rule->save();

        $record->id = $rule->id;
        $record->formId = $form->getId();
        $record->save();

        $existingConditions = $rule
            ->getConditions()
            ->indexBy('uid')
            ->all()
        ;

        $usedConditionUids = [];
        foreach ($payload->conditions as $condition) {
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

    private function getExistingRule(int $formId): ?SubmitFormRuleRecord
    {
        return SubmitFormRuleRecord::getExistingRule($formId);
    }
}
