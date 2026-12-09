import { act, type ReactNode } from "react";
import { createRoot, type Root } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

import { LimitedUsers } from "./limited-users";
import type { ListResponse } from "./limited-users.types";

const state = vi.hoisted(() => ({
  canConfigure: true,
  pro: true,
  profiles: [] as ListResponse,
}));
vi.mock("@config/freeform/freeform.config", () => ({
  Edition: { Pro: "pro" },
  default: {
    editions: { isAtLeast: () => state.pro },
    metadata: { craft: { is5: true } },
    permissions: {
      get settings() {
        return state.canConfigure;
      },
    },
  },
}));
vi.mock("./limited-users.queries", () => ({
  useLimitedUsersQuery: () => ({
    data: state.profiles,
    isFetching: false,
    isError: false,
  }),
  useLimitedUsersDeleteMutation: () => ({ mutate: vi.fn() }),
}));
vi.mock("@ff-client/utils/translations", () => ({
  default: (text: string, params: Record<string, unknown> = {}) =>
    text.replace(/\{(\w+)\}/g, (_, key) => String(params[key] ?? `{${key}}`)),
}));
vi.mock("@ff-client/hooks/use-sidebar-select", () => ({
  useSidebarSelect: (): void => {},
}));
vi.mock("@components/breadcrumbs/breadcrumbs", () => ({
  Breadcrumb: (): null => null,
}));
vi.mock("../settings/settings.sidebar", () => ({
  SettingsSidebar: (): null => null,
}));
vi.mock("@components/empty-block/empty-block", () => ({
  EmptyBlock: (): null => null,
}));
vi.mock("./limited-users.styles", () => ({
  SettingsPage: ({ children }: { children: ReactNode }) => (
    <div>{children}</div>
  ),
}));

let host: HTMLDivElement;
let root: Root;
beforeEach(() => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  state.canConfigure = true;
  state.pro = true;
  state.profiles = [];
  host = document.createElement("div");
  document.body.append(host);
  root = createRoot(host);
});
afterEach(() => {
  act(() => root.unmount());
  host.remove();
  vi.unstubAllGlobals();
});
function render() {
  act(() =>
    root.render(
      <MemoryRouter>
        <LimitedUsers />
      </MemoryRouter>,
    ),
  );
}

it("offers profile creation to Pro users with settings permission", () => {
  render();
  expect(host.querySelector(".ff-empty-state a.btn")?.textContent).toBe(
    "Create profile",
  );
  expect(host.textContent).toContain("New profile");
});

it("keeps the empty state but hides both creation controls without settings permission", () => {
  state.canConfigure = false;
  render();
  expect(host.querySelector(".ff-empty-state h2")?.textContent).toBe(
    "No Limited Users profiles yet",
  );
  expect(host.querySelector("a.btn")).toBeNull();
  expect(host.textContent).not.toContain("New profile");
  expect(host.textContent).toContain("View documentation");
});

it("does not offer profile creation below Pro even with settings permission", () => {
  state.pro = false;
  render();
  expect(host.querySelector("a.btn")).toBeNull();
  expect(host.querySelector(".ff-empty-state")).toBeNull();
});

it("limits selection to visible profiles when searching", () => {
  state.profiles = [
    { id: 1, name: "Editors", description: "Content team" },
    { id: 2, name: "Analysts", description: "Reporting" },
  ];
  render();
  const selectAll = host.querySelector(
    "thead craft-checkbox",
  ) as HTMLElement & {
    checked: boolean;
  };
  act(() => {
    selectAll.checked = true;
    selectAll.dispatchEvent(new Event("change", { bubbles: true }));
  });
  expect(host.querySelector("output")?.textContent).toBe("2 selected");

  const search = host.querySelector("craft-input-search") as HTMLElement & {
    value: string;
  };
  act(() => {
    search.value = "reporting";
    search.dispatchEvent(new Event("input", { bubbles: true }));
  });
  expect(host.querySelector("output")?.textContent).toBe("1 selected");
  expect(host.querySelectorAll("tbody tr")).toHaveLength(1);
  expect(host.querySelector("tbody tr")?.textContent).toContain("Analysts");
});
