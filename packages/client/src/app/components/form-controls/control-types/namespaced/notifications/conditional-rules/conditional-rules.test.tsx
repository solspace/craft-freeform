import { PropertyType } from "@ff-client/types/properties";
import { Combinator, type Condition } from "@ff-client/types/rules";
import { act, type PropsWithChildren } from "react";
import { createRoot } from "react-dom/client";
import { expect, it, vi } from "vitest";
import ConditionalNotificationRules from "./conditional-rules";

const fixture = vi.hoisted(() => {
  const conditions: Condition[] = [];
  const rule = { uid: "rule", send: 0, combinator: "and", conditions };
  return {
    rule,
    dispatch: vi.fn(),
    translate: vi.fn((text: string) => text),
    state: {
      form: { id: 1 },
      rules: { notifications: { initialized: true, items: [rule] } },
    },
  };
});

vi.mock("@components/form-controls/control", () => ({
  Control: ({ children }: PropsWithChildren) => children,
}));
vi.mock("@editor/builder/tabs/rules/conditions/table/condition-table", () => ({
  ConditionTable: (): null => null,
}));
vi.mock("@editor/store", () => ({
  useAppDispatch: () => fixture.dispatch,
}));
vi.mock("@ff-client/queries/rules", () => ({
  useQueryNotificationRules: () => ({ isFetched: true, data: [fixture.rule] }),
}));
vi.mock("@ff-client/utils/translations", () => ({
  default: fixture.translate,
}));
vi.mock("react-redux", () => ({
  useSelector: (selector: (state: typeof fixture.state) => unknown) =>
    selector(fixture.state),
}));

it("shows a persisted zero as Don’t send and writes boolean and combinator choices", () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  fixture.dispatch.mockClear();
  const host = document.createElement("div");
  document.body.append(host);
  const root = createRoot(host);

  try {
    act(() =>
      root.render(
        <ConditionalNotificationRules
          property={{ type: PropertyType.ConditionalRules, handle: "rule" }}
          value="rule"
          context={{
            uid: "notification",
            name: "QA",
            className: "",
            enabled: false,
          }}
          updateValue={vi.fn()}
        />,
      ),
    );

    const [action, match] = host.querySelectorAll("craft-select-rich");
    expect(action.getAttribute("value")).toBe("skip");
    expect(match.getAttribute("value")).toBe(Combinator.And);

    Object.assign(action, { value: "send" });
    Object.assign(match, { value: Combinator.Or });
    act(() => {
      action.dispatchEvent(new Event("change", { bubbles: true }));
      match.dispatchEvent(new Event("change", { bubbles: true }));
    });

    expect(fixture.dispatch).toHaveBeenNthCalledWith(1, {
      type: "rules/notifications/modifySend",
      payload: { ruleUid: "rule", send: true },
    });
    expect(fixture.dispatch).toHaveBeenNthCalledWith(2, {
      type: "rules/notifications/modifyCombinator",
      payload: { ruleUid: "rule", combinator: Combinator.Or },
    });
  } finally {
    act(() => root.unmount());
    host.remove();
    vi.unstubAllGlobals();
  }
});

it("keeps the rule controls in the order of the translated sentence", () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  fixture.translate.mockImplementation((text) =>
    text.startsWith("{action}")
      ? "Wenn {match} Regeln zutreffen: {action}"
      : text,
  );
  const host = document.createElement("div");
  document.body.append(host);
  const root = createRoot(host);

  try {
    act(() =>
      root.render(
        <ConditionalNotificationRules
          property={{ type: PropertyType.ConditionalRules, handle: "rule" }}
          value="rule"
          context={{
            uid: "notification",
            name: "QA",
            className: "",
            enabled: false,
          }}
          updateValue={vi.fn()}
        />,
      ),
    );

    const controls = Array.from(host.querySelectorAll("craft-select-rich"));
    expect(controls.map((control) => control.getAttribute("label"))).toEqual([
      "Rule matching",
      "Rule action",
    ]);
    expect(host.textContent).not.toMatch(/\{(?:action|match)\}/);
  } finally {
    act(() => root.unmount());
    host.remove();
    fixture.translate.mockReset();
    vi.unstubAllGlobals();
  }
});
