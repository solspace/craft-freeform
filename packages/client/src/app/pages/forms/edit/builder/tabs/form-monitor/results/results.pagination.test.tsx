import type { FormTest } from "@ff-client/types/form-monitor";
import { act, type PropsWithChildren } from "react";
import { createRoot } from "react-dom/client";
import { MemoryRouter, Outlet, Route, Routes } from "react-router-dom";
import { expect, it, vi } from "vitest";
import { FMResults } from "./results";

vi.mock("@components/elements/tooltip/tooltip", () => ({
  Tooltip: ({ children }: PropsWithChildren) => children,
}));
vi.mock("../form-monitor.screenshot.modal.hooks", () => ({
  useScreenshotModal: () => vi.fn(),
}));
vi.mock("./results.tabs", () => ({ ResultsTabs: (): null => null }));

it("renders directional chevrons and disables paging at the ends of the results", () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const scroll = vi.spyOn(window, "scrollTo").mockImplementation(() => {});
  const host = document.createElement("div");
  document.body.append(host);
  const root = createRoot(host);
  const tests = Array.from(
    { length: 201 },
    (_, index): FormTest => ({
      id: index + 1,
      status: "success",
      totalStatus: "success",
      response: "",
      responseCode: 200,
      submissionDuration: 0,
      notifications: [],
    }),
  );
  const context = {
    formTestsQuery: { data: { formId: 1, tests: [{ tests }] } },
  };

  const pager = () => ({
    previous: host.querySelector<HTMLButtonElement>(
      'button[aria-label="Previous Page"]',
    ),
    next: host.querySelector<HTMLButtonElement>(
      'button[aria-label="Next Page"]',
    ),
  });

  try {
    act(() =>
      root.render(
        <MemoryRouter>
          <Routes>
            <Route element={<Outlet context={context} />}>
              <Route index element={<FMResults />} />
            </Route>
          </Routes>
        </MemoryRouter>,
      ),
    );

    const { previous, next } = pager();
    expect(previous?.disabled).toBe(true);
    expect(next?.disabled).toBe(false);
    expect(previous?.querySelector("svg path")?.getAttribute("transform")).toBe(
      "rotate(90 12 12)",
    );
    expect(next?.querySelector("svg path")?.getAttribute("transform")).toBe(
      "rotate(-90 12 12)",
    );

    act(() => pager().next?.click());
    expect(pager().previous?.disabled).toBe(false);
    expect(pager().next?.disabled).toBe(false);
    act(() => pager().next?.click());
    expect(pager().previous?.disabled).toBe(false);
    expect(pager().next?.disabled).toBe(true);
  } finally {
    act(() => root.unmount());
    host.remove();
    scroll.mockRestore();
    vi.unstubAllGlobals();
  }
});
