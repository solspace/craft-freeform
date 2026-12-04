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

function setup() {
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

afterEach(() => document.body.replaceChildren());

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
