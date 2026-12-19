import { afterEach, describe, expect, it, vi } from "vitest";
import { attachDateRangePicker } from "./date-range-picker";

afterEach(() => document.body.replaceChildren());

function mount(value = "") {
  const form = document.createElement("form");
  const container = document.createElement("div");
  const input = document.createElement("input");
  input.name = "rangeStart";
  input.value = value;
  container.append(input);
  form.append(container);
  document.body.append(form);
  attachDateRangePicker(input, "Choose Range Start date");
  const trigger = container.querySelector<HTMLElement>("craft-button")!;
  const picker = document.getElementById(input.getAttribute("aria-controls")!)!;
  return { form, input, trigger, picker };
}

describe("export date ranges", () => {
  it("keeps relative text when opening and dismissing the calendar", () => {
    const { input, trigger, picker } = mount("15 days ago");
    trigger.click();
    expect(picker.hidden).toBe(false);
    expect(input.value).toBe("15 days ago");
    picker.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" }));
    expect(picker.hidden).toBe(true);
    expect(input.value).toBe("15 days ago");
    expect(document.activeElement).toBe(input);
  });

  it("writes a selected ISO date and notifies form listeners", () => {
    const { form, input, trigger, picker } = mount("2026-11-01");
    const changed = vi.fn();
    form.addEventListener("change", changed);
    trigger.click();
    picker.querySelector<HTMLButtonElement>('[data-day="2026-11-09"]')!.click();
    expect(input.value).toBe("2026-11-09");
    expect(changed).toHaveBeenCalledOnce();
    expect([...new FormData(form).entries()]).toEqual([
      ["rangeStart", "2026-11-09"],
    ]);
  });

  it("reflects manually entered ISO dates and can clear the range", () => {
    const { input, trigger, picker } = mount("today");
    input.value = "2026-11-09";
    input.dispatchEvent(new Event("input", { bubbles: true }));
    trigger.click();
    const selection = picker.querySelector<HTMLElement>(
      '[aria-selected="true"]',
    );
    expect(selection?.dataset.day).toBe("2026-11-09");
    Array.from(picker.querySelectorAll("button"))
      .find((button) => button.textContent === "Clear")!
      .click();
    expect(input.value).toBe("");
  });
});
