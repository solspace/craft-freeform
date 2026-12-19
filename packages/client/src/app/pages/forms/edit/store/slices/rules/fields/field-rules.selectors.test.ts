import type { RootState } from "@editor/store";
import { Combinator, Display, Operator } from "@ff-client/types/rules";
import { expect, it } from "vitest";
import { fieldRuleSelectors } from "./field-rules.selectors";

const ruleFor = (field: string) => ({
  uid: `rule-${field}`,
  enabled: true,
  combinator: Combinator.And,
  conditions: [
    { uid: field, field, operator: Operator.Equals, value: "example" },
  ],
});

it("marks references across all four layout rule types and drops removed references", () => {
  const fieldRule = {
    ...ruleFor("in-field"),
    field: "owner",
    display: Display.Show,
  };
  const state = {
    rules: {
      fields: { items: [fieldRule] },
      pages: { items: [{ ...ruleFor("in-page"), page: "page-1" }] },
      submitForm: { item: ruleFor("in-submit") },
      buttons: {
        items: [
          {
            ...ruleFor("in-button"),
            page: "page-1",
            button: "submit",
            display: Display.Hide,
          },
        ],
      },
    },
  } as RootState;

  for (const uid of ["in-field", "in-page", "in-submit", "in-button"]) {
    expect(fieldRuleSelectors.isInCondition(uid)(state)).toBe(true);
    expect(fieldRuleSelectors.hasRule(uid)(state)).toBe(false);
  }
  expect(fieldRuleSelectors.hasRule("owner")(state)).toBe(true);
  expect(fieldRuleSelectors.one("owner")(state)).toBe(fieldRule);
  expect(fieldRuleSelectors.isInCondition("owner")(state)).toBe(false);

  const updated = {
    ...state,
    rules: { ...state.rules, submitForm: {} },
  };
  expect(fieldRuleSelectors.isInCondition("in-submit")(updated)).toBe(false);
  expect(fieldRuleSelectors.isInCondition("in-button")(updated)).toBe(true);
});
