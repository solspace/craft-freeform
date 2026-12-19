import { readFileSync } from "node:fs";
import path from "node:path";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const built = readFileSync(
  path.resolve("../plugin/src/Resources/js/scripts/cp/settings/diagnostics.js"),
  "utf8",
);

for (const name of ["source", "built asset"]) {
  const initialize = async () => {
    if (name === "source") {
      vi.resetModules();
      await import("./diagnostics.js");
    } else {
      new Function(built)();
    }
  };

  describe(`diagnostics copy button (${name})`, () => {
    let button: HTMLButtonElement;
    let report: HTMLTextAreaElement;
    let disclosure: HTMLDetailsElement;
    let status: HTMLElement;
    let writeText: ReturnType<typeof vi.fn>;

    beforeEach(async () => {
      vi.useFakeTimers();
      document.body.innerHTML = `
        <button id="freeform-copy-diagnostics">Copy Support Report</button>
        <span id="freeform-diagnostic-copy-status" role="status"></span>
        <div id="freeform-diagnostics" data-copy-success="Report copied." data-copy-fallback="Copy using your keyboard.">
          <details class="ff-diag-report"><textarea id="freeform-diagnostic-report" readonly>Freeform Diagnostics\nWarning: check settings</textarea></details>
        </div>`;
      button = document.querySelector("button")!;
      report = document.querySelector("textarea")!;
      disclosure = document.querySelector("details")!;
      status = document.getElementById("freeform-diagnostic-copy-status")!;
      writeText = vi.fn().mockResolvedValue(undefined);
      Object.defineProperty(navigator, "clipboard", {
        configurable: true,
        value: { writeText },
      });
      await initialize();
    });

    afterEach(() => {
      vi.useRealTimers();
      vi.restoreAllMocks();
      document.body.innerHTML = "";
    });

    it("copies the full report and shows confirmation for three seconds", async () => {
      button.click();
      await Promise.resolve();
      expect(writeText).toHaveBeenCalledWith(report.value);
      expect(button.textContent).toBe("Copy Support Report");
      expect(status.textContent).toBe("Report copied.");
      expect(disclosure.open).toBe(false);
      vi.advanceTimersByTime(2999);
      expect(status.textContent).toBe("Report copied.");
      vi.advanceTimersByTime(1);
      expect(status.textContent).toBe("");
    });

    it("restarts the feedback timer when copying again", async () => {
      button.click();
      await Promise.resolve();
      vi.advanceTimersByTime(2000);
      button.click();
      await Promise.resolve();
      vi.advanceTimersByTime(2000);
      expect(status.textContent).toBe("Report copied.");
      vi.advanceTimersByTime(1000);
      expect(status.textContent).toBe("");
    });

    it.each(["rejected", "unavailable"])(
      "opens and selects the report when clipboard is %s",
      async (failure) => {
        if (failure === "rejected")
          writeText.mockRejectedValue(new Error("Clipboard denied"));
        else
          Object.defineProperty(navigator, "clipboard", {
            configurable: true,
            value: undefined,
          });
        button.click();
        await Promise.resolve();
        expect(disclosure.open).toBe(true);
        expect(document.activeElement).toBe(report);
        expect(report.selectionStart).toBe(0);
        expect(report.selectionEnd).toBe(report.value.length);
        expect(status.textContent).toBe("Copy using your keyboard.");
        expect(button.textContent).toBe("Copy Support Report");
      },
    );

    it("safely skips pages without the diagnostics report", async () => {
      document.body.innerHTML = "";
      await expect(initialize()).resolves.toBeUndefined();
    });
  });
}
