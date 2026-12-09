import { EscapeStackProvider } from "@ff-client/contexts/escape/escape.context";
import { act } from "react";
import { createRoot, type Root } from "react-dom/client";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { WidgetTypeMenu } from "./card.widget-menu";

vi.mock("@ff-client/utils/translations", () => ({
  default: (text: string) => text,
}));
const permission = vi.hoisted(() => ({
  activity: true,
  integrations: "manage",
}));
vi.mock("@config/freeform/freeform.config", () => ({
  default: {
    permissions: {
      get integrations() {
        return permission.integrations;
      },
    },
    metadata: {
      freeform: {
        get canViewActivity() {
          return permission.activity;
        },
      },
    },
  },
}));
let host: HTMLDivElement, root: Root;
const select = vi.fn();
beforeEach(async () => {
  (
    globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }
  ).IS_REACT_ACT_ENVIRONMENT = true;
  select.mockReset();
  permission.activity = true;
  permission.integrations = "manage";
  host = document.createElement("div");
  document.body.append(host);
  root = createRoot(host);
  await act(async () =>
    root.render(
      <EscapeStackProvider>
        <WidgetTypeMenu onSelect={select} />
      </EscapeStackProvider>,
    ),
  );
});
afterEach(async () => {
  await act(async () => root.unmount());
  host.remove();
});

it.each([
  ["Linear Chart", "linear"],
  ["Radial Chart", "radial"],
  ["Recent Submissions", "recent"],
  ["Quick Form", "quick-form"],
  ["Activity & Health", "activity-health"],
  ["Integration Status", "integration-status"],
])("selects %s and closes the menu", async (label, type) => {
  const trigger = host.querySelector("button");
  await act(async () => {
    trigger.focus();
    trigger.click();
  });
  const menu = document.querySelector('[role="dialog"]');
  const buttons = [...menu.querySelectorAll("button")];
  expect(buttons.map((button) => button.textContent)).toEqual([
    "Linear Chart",
    "Radial Chart",
    "Recent Submissions",
    "Quick Form",
    "Activity & Health",
    "Integration Status",
  ]);
  await act(async () =>
    buttons.find((button) => button.textContent === label).click(),
  );
  expect(select).toHaveBeenCalledExactlyOnceWith(type);
  expect(document.querySelector('[role="dialog"]')).toBeNull();
  expect(document.activeElement).toBe(trigger);
  expect(trigger.textContent).toBe("Widgets");
  expect(trigger.getAttribute("aria-label")).toBe("Insert widget");
});

it("dismisses with Escape without selecting a widget", async () => {
  await act(async () => {
    host.querySelector("button").focus();
    host.querySelector("button").click();
  });
  await act(async () =>
    document.dispatchEvent(
      new KeyboardEvent("keydown", { key: "Escape", bubbles: true }),
    ),
  );
  expect(document.querySelector('[role="dialog"]')).toBeNull();
  expect(select).not.toHaveBeenCalled();
});

it("does not offer log data to users without log access", async () => {
  permission.activity = false;
  await act(async () => host.querySelector("button").click());
  expect(document.querySelector('[role="dialog"]').textContent).not.toContain(
    "Activity & Health",
  );
});

it("does not offer Integration Status without integrations access", async () => {
  permission.integrations = "none";
  await act(async () => host.querySelector("button").click());
  expect(document.querySelector('[role="dialog"]').textContent).not.toContain(
    "Integration Status",
  );
});
