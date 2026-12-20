import { Control } from "@components/form-controls/control";
import type { ControlType } from "@components/form-controls/types";
import { ConditionTable } from "@editor/builder/tabs/rules/conditions/table/condition-table";
import { useAppDispatch } from "@editor/store";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { notificationRuleActions } from "@editor/store/slices/rules/notifications";
import { notificationRuleSelectors } from "@editor/store/slices/rules/notifications/notification-rules.selectors";
import { useQueryNotificationRules } from "@ff-client/queries/rules";
import type { Notification } from "@ff-client/types/notifications";
import type { ConditionalRulesProperty } from "@ff-client/types/properties";
import { Combinator } from "@ff-client/types/rules";
import translate from "@ff-client/utils/translations";
import { generateUuid } from "@ff-client/utils/uuid";
import type React from "react";
import { createElement, useEffect, useRef } from "react";
import { useSelector } from "react-redux";

import {
  ConditionalRulesLayout,
  RuleOption,
  RuleSummary,
} from "./conditional-rules.styles";

const sendOptions = [
  { value: "send", label: "Send", icon: "paper-plane", color: "emerald" },
  { value: "skip", label: "Don't send", icon: "bell-slash", color: "rose" },
] as const;

const matchOptions = [
  { value: Combinator.And, label: "all", checks: 3, color: "blue" },
  { value: Combinator.Or, label: "any", checks: 1, color: "violet" },
] as const;

type RuleOptionData<Value extends string> = {
  value: Value;
  label: string;
  color: string;
} & ({ icon: string } | { checks: 1 | 3 });

function ChecklistIcon({ checks }: { checks: 1 | 3 }) {
  return (
    <svg
      width="16"
      height="16"
      viewBox="0 0 16 16"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.25"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      {[3, 8, 13].map((y, index) => (
        <g key={y} transform={`translate(0 ${y})`}>
          {index < checks ? (
            <path d="m1.5 0 1.25 1.25L5 -1.25" />
          ) : (
            <rect x="1.75" y="-1.25" width="2.5" height="2.5" rx="0.35" />
          )}
          <path d="M7.5 0h7" />
        </g>
      ))}
    </svg>
  );
}

function RuleSelect<Value extends string>({
  label,
  value,
  options,
  disabled,
  onChange,
}: {
  label: string;
  value: Value;
  options: readonly RuleOptionData<Value>[];
  disabled: boolean;
  onChange: (value: Value) => void;
}) {
  return createElement(
    "craft-select-rich",
    {
      label: translate(label),
      "label-sr-only": true,
      value,
      disabled,
      onchange: (event: Event) => {
        const select = event.currentTarget as HTMLElement & { value: string };
        const option = options.find(({ value }) => value === select.value);
        if (option) onChange(option.value);
      },
    },
    options.map((option) =>
      createElement(
        "craft-option",
        { key: option.value, value: option.value },
        <RuleOption>
          <span data-color={option.color} aria-hidden="true">
            {"checks" in option ? (
              <ChecklistIcon checks={option.checks} />
            ) : (
              createElement("craft-icon", { name: option.icon })
            )}
          </span>
          <span>{translate(option.label)}</span>
        </RuleOption>,
      ),
    ),
  );
}

const ConditionalNotificationRules: React.FC<
  ControlType<ConditionalRulesProperty, Notification>
> = ({ property, updateValue, value, context, errors }) => {
  const dispatch = useAppDispatch();
  const generatedValues = useRef<string[]>([]);

  const { id: formId } = useSelector(formSelectors.current);
  const { data, isFetched } = useQueryNotificationRules(formId);

  const isInitialized = useSelector(notificationRuleSelectors.isInitialized);
  const rule = useSelector(notificationRuleSelectors.one(value));

  const { uid: notificationUid } = context;

  useEffect(() => {
    if (generatedValues.current.includes(value)) {
      return;
    }

    if (isFetched && isInitialized) {
      if (value && data.find((rule) => rule.uid === value)) {
        return;
      }

      const ruleUid = generateUuid();
      generatedValues.current.push(ruleUid);

      dispatch(
        notificationRuleActions.add({
          ruleUid,
          notificationUid,
        }),
      );
      updateValue(ruleUid);
    }
  }, [
    isInitialized,
    data,
    isFetched,
    value,
    dispatch,
    notificationUid,
    updateValue,
  ]);

  const action = (
    <RuleSelect
      key="action"
      label="Rule action"
      value={(rule?.send ?? true) ? "send" : "skip"}
      options={sendOptions}
      disabled={!rule}
      onChange={(value) =>
        dispatch(
          notificationRuleActions.modifySend({
            ruleUid: rule.uid,
            send: value === "send",
          }),
        )
      }
    />
  );
  const match = (
    <RuleSelect
      key="match"
      label="Rule matching"
      value={rule?.combinator ?? Combinator.Or}
      options={matchOptions}
      disabled={!rule}
      onChange={(value) =>
        dispatch(
          notificationRuleActions.modifyCombinator({
            ruleUid: rule.uid,
            combinator: value,
          }),
        )
      }
    />
  );
  const summaryControls: Record<string, React.ReactNode> = {
    "{action}": action,
    "{match}": match,
  };
  const summary = translate(
    "{action} a notification when {match} of the following rules match:",
  )
    .split(/(\{action\}|\{match\})/)
    .map((part) => summaryControls[part] ?? part);

  return (
    <Control property={property} errors={errors}>
      <ConditionalRulesLayout>
        <RuleSummary>{summary}</RuleSummary>

        <ConditionTable
          editableTable
          loading={!rule}
          conditions={rule ? rule.conditions : []}
          onChange={(conditions) => {
            dispatch(
              notificationRuleActions.modifyConditions({
                ruleUid: rule.uid,
                conditions,
              }),
            );
          }}
        />
      </ConditionalRulesLayout>
    </Control>
  );
};

export default ConditionalNotificationRules;
