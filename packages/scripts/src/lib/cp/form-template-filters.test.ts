import { afterEach, expect, it, vi } from "vitest";
import "./form-template-filters";

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  history.replaceState(null, "", "/");
});

it("debounces search, keeps all dropdown values, and ignores a stale response", async () => {
  vi.useFakeTimers();
  document.body.innerHTML = `
    <form data-form-template-filters action="/form-templates">
      <craft-input-search id="form-template-search" name="search"></craft-input-search>
      <craft-select-rich name="form"></craft-select-rich>
      <craft-select-rich name="type"></craft-select-rich>
      <craft-select-rich name="usage"></craft-select-rich>
      <a href="/form-templates" data-form-template-clear hidden>Clear filters</a>
    </form>
    <p data-form-template-filter-error hidden>Could not update the template list.</p>
    <div data-form-template-results>Previous results</div>`;
  const search = document.querySelector<HTMLElement & { value: string }>(
    "#form-template-search",
  )!;
  const [form, type, usage] = document.querySelectorAll<
    HTMLElement & { value: string }
  >("craft-select-rich");
  const results = document.querySelector("[data-form-template-results]")!;
  const response = (label: string) => ({
    ok: true,
    text: async () => `<div data-form-template-results>${label}</div>`,
  });
  let completeFirst!: (value: ReturnType<typeof response>) => void;
  const fetch = vi
    .fn()
    .mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          completeFirst = resolve;
        }),
    )
    .mockResolvedValueOnce(response("Current results"))
    .mockResolvedValueOnce(response("All templates"));
  vi.stubGlobal("fetch", fetch);

  form.value = "24";
  type.value = "Conditional";
  usage.value = "enabled";
  search.value = "Partner";
  search.dispatchEvent(new Event("input", { bubbles: true }));
  await vi.advanceTimersByTimeAsync(249);
  expect(fetch).not.toHaveBeenCalled();
  await vi.advanceTimersByTimeAsync(1);
  const [firstUrl, firstRequest] = fetch.mock.calls[0];
  expect(Object.fromEntries(new URL(firstUrl).searchParams)).toEqual({
    search: "Partner",
    form: "24",
    type: "Conditional",
    usage: "enabled",
  });

  usage.value = "disabled";
  usage.dispatchEvent(new Event("change", { bubbles: true }));
  await vi.runAllTimersAsync();
  expect(firstRequest.signal.aborted).toBe(true);
  expect(location.search).toContain("usage=disabled");
  expect(results.textContent).toBe("Current results");

  completeFirst(response("Stale results"));
  await vi.runAllTimersAsync();
  expect(results.textContent).toBe("Current results");

  document
    .querySelector<HTMLAnchorElement>("[data-form-template-clear]")!
    .click();
  await vi.runAllTimersAsync();
  expect(results.textContent).toBe("All templates");
  expect(location.search).toBe("");
  expect(search.value).toBe("");
  expect([form.value, type.value, usage.value]).toEqual(["", "", ""]);
});
