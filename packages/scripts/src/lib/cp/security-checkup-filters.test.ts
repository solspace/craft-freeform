import { afterEach, expect, it, vi } from "vitest";
import "./security-checkup-filters";

function mountFilters() {
  document.body.innerHTML = `
    <form data-checkup-filters action="/security-checkup">
      <craft-input-search data-checkup-search><input name="q"></craft-input-search>
      <craft-select-rich name="status">
        <input name="status" type="hidden">
        <span data-checkup-count="enabled">4</span>
      </craft-select-rich>
      <a data-checkup-clear hidden href="/security-checkup">Clear filters</a>
    </form>
    <p data-checkup-announcement></p>
    <div data-checkup-filter-error hidden><button data-checkup-retry>Try again</button></div>
    <div data-checkup-results>Previous results</div>
  `;
  return {
    query: document.querySelector<HTMLInputElement>('[name="q"]')!,
    status: document.querySelector<HTMLInputElement>('input[name="status"]')!,
    results: document.querySelector<HTMLElement>("[data-checkup-results]")!,
  };
}

function response(text: string) {
  return {
    ok: true,
    text: async () =>
      `<div data-checkup-results data-counts='{"enabled":"1"}' data-announcement="1 result">${text}</div>`,
  };
}

afterEach(() => {
  document.body.replaceChildren();
  history.replaceState(null, "", "/");
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

it("debounces search and applies only the latest response after a native selector changes", async () => {
  vi.useFakeTimers();
  let completeOldRequest: (value: ReturnType<typeof response>) => void =
    () => {};
  const fetch = vi
    .fn()
    .mockReturnValueOnce(
      new Promise((resolve) => {
        completeOldRequest = resolve;
      }),
    )
    .mockResolvedValueOnce(response("New results"));
  vi.stubGlobal("fetch", fetch);
  const { query, status, results } = mountFilters();

  query.value = "Form";
  query.dispatchEvent(
    new InputEvent("input", { bubbles: true, isComposing: true }),
  );
  await vi.advanceTimersByTimeAsync(250);
  expect(fetch).not.toHaveBeenCalled();

  query.dispatchEvent(new Event("compositionend", { bubbles: true }));
  await vi.advanceTimersByTimeAsync(249);
  expect(fetch).not.toHaveBeenCalled();
  await vi.advanceTimersByTimeAsync(1);
  expect(fetch).toHaveBeenCalledOnce();

  status.value = "enabled";
  status.dispatchEvent(new Event("change", { bubbles: true }));
  await vi.advanceTimersByTimeAsync(0);
  expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
  expect(results.textContent).toBe("New results");
  expect(location.search).toBe("?q=Form&status=enabled");
  expect(document.querySelector("[data-checkup-count]")?.textContent).toBe("1");
  expect(
    document.querySelector("[data-checkup-announcement]")?.textContent,
  ).toBe("1 result");

  completeOldRequest(response("Outdated results"));
  await vi.advanceTimersByTimeAsync(0);
  expect(results.textContent).toBe("New results");
});

it("keeps the previous results after an error and retries the current filters", async () => {
  vi.useFakeTimers();
  vi.stubGlobal(
    "fetch",
    vi
      .fn()
      .mockRejectedValueOnce(new Error("Offline"))
      .mockResolvedValueOnce(response("Updated")),
  );
  const { query, results } = mountFilters();
  query.value = "Twig";
  query.dispatchEvent(new InputEvent("input", { bubbles: true }));
  await vi.advanceTimersByTimeAsync(250);

  const error = document.querySelector<HTMLElement>(
    "[data-checkup-filter-error]",
  )!;
  expect(error.hidden).toBe(false);
  expect(results.textContent).toBe("Previous results");
  expect(results.hasAttribute("aria-busy")).toBe(false);

  error.querySelector("button")?.click();
  await vi.advanceTimersByTimeAsync(0);
  expect(error.hidden).toBe(true);
  expect(results.textContent).toBe("Updated");
  expect(location.search).toBe("?q=Twig");
});

it("keeps filters in the scan link and loads the settings in an expanded group", async () => {
  vi.useFakeTimers();
  const { query, results } = mountFilters();
  const scanTab = document.createElement("a");
  scanTab.dataset.checkupScanTab = "";
  document.body.prepend(scanTab);
  const fetch = vi
    .fn()
    .mockResolvedValueOnce({
      ok: true,
      text: async () => `<div data-checkup-results data-counts="{}" data-scan-url="/twig-scan?q=Twig">
        <details data-checkup-group="overview:twig"><summary>Twig</summary>
          <div data-checkup-group-url="/security-checkup?group=twig">
            <p data-checkup-group-loading hidden>Loading</p><p data-checkup-group-error hidden>Could not load</p>
          </div>
        </details></div>`,
    })
    .mockResolvedValueOnce({
      ok: true,
      text: async () =>
        "<ul data-checkup-group-rows><li>Advanced Twig setting</li></ul>",
    });
  vi.stubGlobal("fetch", fetch);

  query.value = "Twig";
  query.dispatchEvent(new Event("input", { bubbles: true }));
  await vi.advanceTimersByTimeAsync(250);
  expect(scanTab.getAttribute("href")).toBe("/twig-scan?q=Twig");
  expect(fetch).toHaveBeenCalledOnce();

  const group = results.querySelector<HTMLDetailsElement>("details")!;
  group.open = true;
  group.dispatchEvent(new Event("toggle"));
  await vi.advanceTimersByTimeAsync(0);
  expect(fetch).toHaveBeenCalledTimes(2);
  expect(group.querySelector("[data-checkup-group-rows]")?.textContent).toBe(
    "Advanced Twig setting",
  );
});
