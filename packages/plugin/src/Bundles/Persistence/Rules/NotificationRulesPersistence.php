<?php

namespace Solspace\Freeform\Bundles\Persistence\Rules;

use CraftCms\Cms\Support\Query;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Models\Eloquent\NotificationRuleModel;
use Solspace\Freeform\Models\Eloquent\RuleRepository;
use Solspace\Freeform\Records\Rules\NotificationRuleRecord;
use Solspace\Freeform\Records\Rules\RuleConditionRecord;
use Solspace\Freeform\Records\Rules\RuleRecord;

class NotificationRulesPersistence extends FeatureBundle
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
        if ($event->hasErrors()) {
            return;
        }

        $form = $event->getForm();
        if (!$form) {
            return;
        }

        $payload = $event->getPayload()->rules->notifications ?? null;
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
            $notification = $event->getNotificationRecord($data->notification);
            if (!$notification) {
                continue;
            }

            if (isset($existingRules[$data->uid])) {
                $record = $existingRules[$data->uid];
                $rule = $record->rule;
            } else {
                $rule = new RuleRecord();
                $rule->uid = $data->uid;
                $record = new NotificationRuleRecord();
            }

            $rule->combinator = $data->combinator;
            $writer->saveBaseRule($rule);
            $writer->saveTypedRule(NotificationRuleModel::class, (int) $rule->id, [
                'notificationId' => (int) $notification->id,
                'send' => (bool) $data->send,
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
            $notification = $event->getNotificationRecord($data->notification);
            if (!$notification) {
                continue;
            }

            if (isset($existingRules[$data->uid])) {
                $record = $existingRules[$data->uid];
                $rule = $record->rule;
            } else {
                $rule = new RuleRecord();
                $rule->uid = $data->uid;

                $record = new NotificationRuleRecord();
            }

            $rule->combinator = $data->combinator;
            $rule->save();

            $record->id = $rule->id;
            $record->notificationId = $notification->id;
            $record->send = $data->send;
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
                    $conditionRecord->uid = StringHelper::UUID();
                    $conditionRecord->dateCreated = Query::prepareDateForDb(new \DateTime());
                }

                $conditionRecord->fieldId = $conditionField->id;
                $conditionRecord->operator = $condition->operator;
                $conditionRecord->value = $condition->value;
                $conditionRecord->dateUpdated = Query::prepareDateForDb(new \DateTime());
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
     * @return NotificationRuleRecord[]
     */
    private function getExistingRules(int $formId): array
    {
        return NotificationRuleRecord::getExistingRules($formId);
    }
}
