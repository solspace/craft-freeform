import type { RootState } from "@editor/store";
import type { FieldRule } from "@ff-client/types/rules";
import { createSelector } from "@reduxjs/toolkit";

const fieldRules = (state: RootState) => state.rules.fields.items;

const rulesByField = createSelector(fieldRules, (rules) => {
  const byField = new Map<string, FieldRule>();
  for (const rule of rules) {
    if (!byField.has(rule.field)) byField.set(rule.field, rule);
  }
  return byField;
});

const fieldsInConditions = createSelector(
  fieldRules,
  (state: RootState) => state.rules.pages.items,
  (state: RootState) => state.rules.submitForm.item,
  (state: RootState) => state.rules.buttons.items,
  (fields, pages, submitForm, buttons) => {
    const referencedFields = new Set<string>();
    for (const rule of [...fields, ...pages, ...buttons]) {
      for (const condition of rule.conditions) {
        referencedFields.add(condition.field);
      }
    }
    for (const condition of submitForm?.conditions ?? []) {
      referencedFields.add(condition.field);
    }
    return referencedFields;
  },
);

export const fieldRuleSelectors = {
  one: (fieldUid: string) => (state: RootState) =>
    rulesByField(state).get(fieldUid),
  isInCondition: (fieldUid: string) => (state: RootState) =>
    fieldsInConditions(state).has(fieldUid),
  usedByFields: (fieldUid: string) =>
    createSelector(fieldRules, (fields) =>
      fields
        .filter((rule) =>
          rule.conditions.some((condition) => condition.field === fieldUid),
        )
        .map((rule) => rule.field),
    ),
  hasRule: (fieldUid: string) => (state: RootState) =>
    rulesByField(state).has(fieldUid),
} as const;
