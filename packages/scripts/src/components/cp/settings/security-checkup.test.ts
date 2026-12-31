import { afterEach, expect, it, vi } from "vitest";
import "./security-checkup";

const panel = `
  <section data-twig-scan-panel data-scan-running-message="Scanning">
    <form action="/twig-scan" data-twig-scan-form>
      <input type="hidden" name="_token" value="test-token">
      <craft-button tabindex="0">Run scan</craft-button>
    </form>
    <div id="twig-scan-feedback" class="hidden">
      <span data-status-icon="notice" hidden></span>
      <span id="twig-scan-status"></span>
    </div>
    <div data-twig-scan-error hidden>Scan failed</div>
    <div data-twig-scan-results>Previous findings</div>
  </section>
`;

function startScan() {
  document.body.innerHTML = panel;
  const form = document.querySelector("form")!;
  form.querySelector<HTMLElement>("craft-button")?.focus();
  const event = new SubmitEvent("submit", { bubbles: true, cancelable: true });
  form.dispatchEvent(event);
  expect(event.defaultPrevented).toBe(true);
  expect(
    document.querySelector("#twig-scan-feedback")?.classList.contains("hidden"),
  ).toBe(false);
  expect(
    document.querySelector<HTMLElement>("[data-twig-scan-results]")?.hidden,
  ).toBe(true);
  return form;
}

afterEach(() => {
  document.body.replaceChildren();
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

it("runs the scan immediately and gives progress at least three seconds before replacing the results", async () => {
  vi.useFakeTimers();
  const fetch = vi.fn().mockResolvedValue({
    ok: true,
    json: async () => ({
      html: panel.replace("Previous findings", "New findings"),
    }),
  });
  vi.stubGlobal("fetch", fetch);
  const form = startScan();

  expect(fetch).toHaveBeenCalledOnce();
  const [[, request]] = fetch.mock.calls;
  expect(request.body.get("_token")).toBe("test-token");
  await vi.advanceTimersByTimeAsync(2999);
  expect(form.isConnected).toBe(true);
  await vi.advanceTimersByTimeAsync(1);
  expect(form.isConnected).toBe(false);
  expect(document.querySelector("[data-twig-scan-results]")?.textContent).toBe(
    "New findings",
  );
});

it("shows previous results again and permits a retry when the scan fails", async () => {
  vi.useFakeTimers();
  vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new Error("Network error")));
  const form = startScan();

  await vi.advanceTimersByTimeAsync(3000);
  expect(form.querySelector("craft-button")?.hasAttribute("disabled")).toBe(
    false,
  );
  expect(
    document.querySelector<HTMLElement>("[data-twig-scan-error]")?.hidden,
  ).toBe(false);
  const results = document.querySelector<HTMLElement>(
    "[data-twig-scan-results]",
  );
  expect(results?.hidden).toBe(false);
  expect(results?.textContent).toBe("Previous findings");
});

it("uses actual version status warnings in Diagnostics and omits successful checks", async () => {
  vi.stubGlobal(
    "fetch",
    vi.fn().mockResolvedValue({
      ok: true,
      text: async () => `
      <dl data-version-cards>
        <div data-checkup-version="freeform">
          <span class="ff-checkup-badge is-warning">Update available</span>
        </div>
        <div data-checkup-version="php">
          <span class="ff-checkup-badge is-success">Active support</span>
        </div>
      </dl>`,
    }),
  );
  document.body.innerHTML = `
    <div data-diagnostic-version-url="/versions">
      <div data-diagnostic-version="freeform" hidden></div>
      <div data-diagnostic-version="php" hidden></div>
    </div>`;

  await vi.waitFor(() => {
    const warning = document.querySelector<HTMLElement>(
      '[data-diagnostic-version="freeform"]',
    );
    expect(warning?.hidden).toBe(false);
    expect(warning?.textContent).toBe("Update available");
    expect(
      document.querySelector<HTMLElement>('[data-diagnostic-version="php"]')
        ?.hidden,
    ).toBe(true);
  });
});
