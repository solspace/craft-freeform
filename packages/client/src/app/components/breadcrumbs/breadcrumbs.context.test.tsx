import { act } from "react";
import { createRoot, type Root } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { afterEach, expect, it, vi } from "vitest";
import { BreadcrumbProvider, useBreadcrumbs } from "./breadcrumbs.context";

vi.mock("./breadcrumbs.site", () => ({
  CraftSiteCrumb: (): null => null,
  SiteCrumb: (): null => null,
}));

let root: Root | undefined;
afterEach(async () => {
  if (root) await act(() => root?.unmount());
  root = undefined;
  document.body.replaceChildren();
});

const Screen = () => {
  useBreadcrumbs({ id: "forms", label: "Forms", url: "/forms" });
  useBreadcrumbs({ id: "layout", label: "Layout", url: "/forms/1" });
  return <input aria-label="Field label" defaultValue="Preserved field" />;
};

it.each(["legacy", "beta", "missing"])(
  "keeps the editor mounted with the %s header",
  async (header) => {
    globalThis.IS_REACT_ACT_ENVIRONMENT = true;
    document.body.innerHTML =
      header === "legacy"
        ? '<div id="crumbs"></div><main></main>'
        : header === "beta"
          ? '<header><div class="cp-header-bar__breadcrumbs"><div class="native-row"></div></div></header><main></main>'
          : "<main></main>";
    const mount = document.querySelector("main")!;
    root = createRoot(mount);
    await act(() =>
      root?.render(
        <MemoryRouter>
          <BreadcrumbProvider>
            <Screen />
          </BreadcrumbProvider>
        </MemoryRouter>,
      ),
    );
    expect(mount.querySelector("input")?.value).toBe("Preserved field");
    if (header === "beta") {
      const trail = document.querySelector(
        '.native-row > craft-breadcrumbs[label="Breadcrumbs"]',
      );
      const crumbs = trail?.querySelectorAll("craft-breadcrumb-item");
      expect(crumbs).toHaveLength(2);
      expect(crumbs?.[0].querySelector("a")?.getAttribute("href")).toBe(
        "/forms",
      );
      expect(crumbs?.[1].textContent).toBe("Layout");
      expect(crumbs?.[1].querySelector("a")).toBeNull();
    } else if (header === "legacy") {
      const link = document.querySelector('nav[aria-label="Breadcrumbs"] a');
      expect(link?.textContent).toBe("Forms");
      expect(link?.getAttribute("href")).toBe("/forms");
    }
  },
);
