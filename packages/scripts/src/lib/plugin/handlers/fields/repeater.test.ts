import type Freeform from "@components/front-end/plugin/freeform";
import events from "@lib/plugin/constants/event-types";
import { afterEach, describe, expect, it, vi } from "vitest";
import RepeaterHandler from "./repeater";

const item = (index: string) => `
  <fieldset data-repeater-item tabindex="-1">
    <legend data-repeater-label></legend>
    <input type="hidden" name="attendees[rows][${index}][_present]" value="1">
    <label for="name-${index}">Name</label>
    <input id="name-${index}" name="attendees[rows][${index}][name-uid]">
    <button type="button" data-repeater-remove></button>
  </fieldset>`;

function setup(withFaker = false) {
  const form = document.createElement("form");
  form.innerHTML = `
    <fieldset data-freeform-repeater data-minimum="0" data-maximum="2"
        data-initial="1" data-item-label="Attendee {n}" data-remove-label="Remove {n}"
        data-added="{item} added." data-removed="{item} removed.">
      <div data-repeater-items>${item("2")}</div>
      <template data-repeater-template>${item("__FF_REPEATER_ITEM__")}</template>
      <button type="button" data-repeater-add>Add attendee</button>
      <div data-repeater-status role="status"></div>
    </fieldset>`;
  if (withFaker) {
    const root = form.querySelector<HTMLElement>("[data-freeform-repeater]")!;
    root.dataset.repeaterFakerUrl = "/repeater/samples";
    root.dataset.repeaterFakerFailed = "{item} added with defaults.";
  }
  document.body.append(form);

  const reload = vi.fn();
  new RepeaterHandler({ form, _resetHandlers: reload } as unknown as Freeform);

  return {
    form,
    reload,
    add: form.querySelector<HTMLButtonElement>("[data-repeater-add]")!,
    rows: () => [...form.querySelectorAll<HTMLElement>("[data-repeater-item]")],
  };
}

afterEach(() => {
  vi.unstubAllGlobals();
  document.body.replaceChildren();
});

describe("RepeaterHandler", () => {
  it("keeps posted indexes stable when adding and removing items", () => {
    const { add, rows, reload } = setup();

    add.click();
    expect(rows()).toHaveLength(2);
    expect(document.activeElement?.id).toBe("name-3");
    expect(add.getAttribute("aria-disabled")).toBe("true");
    add.click();
    expect(rows()).toHaveLength(2);

    rows()[0]
      .querySelector<HTMLButtonElement>("[data-repeater-remove]")
      ?.click();
    expect(document.activeElement).toBe(rows()[0]);
    expect(rows()[0].textContent).toContain("Attendee 1");
    expect(rows()[0].querySelector("label")?.htmlFor).toBe("name-3");

    add.click();
    expect(rows()[1].querySelector("label")?.htmlFor).toBe("name-4");
    expect(reload).toHaveBeenCalledTimes(3);
  });

  it("clears a missing item highlight when an answer is entered", () => {
    const { rows } = setup();
    const [row] = rows();
    const field = row.querySelector<HTMLInputElement>(
      "input:not([type=hidden])",
    )!;
    row.setAttribute("data-repeater-item-missing", "");
    row.setAttribute("aria-invalid", "true");
    row.setAttribute("aria-describedby", "min-error");

    field.value = " ";
    field.dispatchEvent(new Event("input", { bubbles: true }));
    expect(row.hasAttribute("data-repeater-item-missing")).toBe(true);

    field.value = "0";
    field.dispatchEvent(new Event("input", { bubbles: true }));
    expect(row.hasAttribute("data-repeater-item-missing")).toBe(false);
    expect(row.hasAttribute("aria-invalid")).toBe(false);
    expect(row.hasAttribute("aria-describedby")).toBe(false);
  });

  it("refreshes only the new row on each Add click", async () => {
    const { add, rows } = setup(true);
    const field = (row: HTMLElement) =>
      row.querySelector<HTMLInputElement>("input:not([type=hidden])")!;
    field(rows()[0]).value = "Entered value";

    const fetch = vi
      .fn()
      .mockResolvedValueOnce({
        ok: true,
        json: async () => ({ values: { "name-uid": "First sample" } }),
      })
      .mockResolvedValueOnce({
        ok: true,
        json: async () => ({ values: { "name-uid": "Second sample" } }),
      });
    vi.stubGlobal("fetch", fetch);

    add.click();
    expect(add.disabled).toBe(true);
    await vi.waitFor(() => expect(field(rows()[1]).value).toBe("First sample"));
    expect(field(rows()[0]).value).toBe("Entered value");

    rows()[1]
      .querySelector<HTMLButtonElement>("[data-repeater-remove]")!
      .click();
    add.click();
    await vi.waitFor(() =>
      expect(field(rows()[1]).value).toBe("Second sample"),
    );
    expect(field(rows()[0]).value).toBe("Entered value");
    expect(fetch).toHaveBeenCalledTimes(2);
  });

  it("adds a row with its template defaults when sample refresh fails", async () => {
    const { add, form, rows } = setup(true);
    vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new Error("Offline")));

    add.click();
    await vi.waitFor(() => expect(rows()).toHaveLength(2));
    expect(add.disabled).toBe(false);
    expect(form.querySelector("[data-repeater-status]")?.textContent).toBe(
      "Attendee 2 added with defaults.",
    );
  });

  it("discards a delayed response after form reset", async () => {
    const { add, form, rows } = setup(true);
    let complete!: (response: unknown) => void;
    const fetch = vi.fn().mockReturnValue(
      new Promise((resolve) => {
        complete = resolve;
      }),
    );
    vi.stubGlobal("fetch", fetch);

    add.click();
    form.dispatchEvent(new Event(events.form.reset));
    const [{ signal }] = fetch.mock.calls.map(([, options]) => options);
    expect(signal.aborted).toBe(true);
    complete({
      ok: true,
      json: async () => ({ values: { "name-uid": "Too late" } }),
    });

    await vi.waitFor(() => expect(add.disabled).toBe(false));
    expect(rows()).toHaveLength(1);
  });

  it("restores the configured initial item count after submission", () => {
    const { add, form, rows } = setup();
    add.click();
    const input = rows()[0].querySelector<HTMLInputElement>(
      "input:not([type=hidden])",
    )!;
    input.value = "Submitted";
    form.dispatchEvent(new Event(events.form.reset));

    expect(rows()).toHaveLength(1);
    expect(
      rows()[0].querySelector<HTMLInputElement>("input:not([type=hidden])")
        ?.value,
    ).toBe("");
  });
});
