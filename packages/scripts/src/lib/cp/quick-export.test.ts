import { beforeEach, describe, expect, it } from "vitest";
import { bindQuickExportFields } from "./quick-export";

describe("Quick Export field selection", () => {
  let form: HTMLFormElement;
  beforeEach(() => {
    document.body.innerHTML = `<form>
      <select name="form_id"><option value="1">Contact</option><option value="2">Quote</option></select>
      <section class="form-field-list" data-id="1">
        <button type="button" data-export-field-selection data-select-label="Select all" data-deselect-label="Deselect all"></button>
        <span data-export-field-count data-count-label="{count} of {total} fields selected"></span>
        <craft-checkbox>
          <input type="hidden" name="export_fields[1][name][checked]" value="">
          <input slot="input" type="checkbox" name="export_fields[1][name][checked]" value="1" checked>
        </craft-checkbox>
        <input type="checkbox" name="export_fields[1][email][checked]" value="1">
      </section>
      <section class="form-field-list" data-id="2">
        <button type="button" data-export-field-selection data-select-label="Select all" data-deselect-label="Deselect all"></button>
        <span data-export-field-count data-count-label="{count} of {total} fields selected"></span>
        <input type="checkbox" name="export_fields[2][message][checked]" value="1" checked>
      </section>
      <section><h2>Formatting options</h2>
        <div data-export-format-choice>
          <input type="hidden" name="formatting[headings]" value="handles">
          <craft-button data-export-format-value="handles" active>Field handles</craft-button>
          <craft-button data-export-format-value="labels">Field labels</craft-button>
        </div>
        <input type="checkbox" name="rememberFormatting" value="1" checked>
      </section>
    </form>`;
    form = document.querySelector("form")!;
    bindQuickExportFields(form);
  });

  it("selects and clears only the current form and reports the selected count", () => {
    const first = form.querySelector<HTMLElement>('[data-id="1"]')!;
    const other = form.querySelector<HTMLInputElement>('[data-id="2"] input')!;
    const action = first.querySelector<HTMLElement>(
      "[data-export-field-selection]",
    )!;
    expect(action.textContent).toBe("Select all");
    action.click();
    expect(first.querySelector("[data-export-field-count]")!.textContent).toBe(
      "2 of 2 fields selected",
    );
    expect(action.textContent).toBe("Deselect all");
    action.click();
    expect(action.textContent).toBe("Select all");
    expect(first.querySelector("[data-export-field-count]")!.textContent).toBe(
      "0 of 2 fields selected",
    );
    expect(
      new FormData(form).getAll("export_fields[1][name][checked]"),
    ).toEqual([""]);
    expect(other.checked).toBe(true);
    expect(other.disabled).toBe(true);
  });

  it("preserves each form's field choices and excludes inactive form fields from the POST", () => {
    const selector = form.querySelector("select")!;
    selector.value = "2";
    selector.dispatchEvent(new Event("change", { bubbles: true }));
    expect([...new FormData(form).keys()]).not.toContain(
      "export_fields[1][name][checked]",
    );
    expect(new FormData(form).get("export_fields[2][message][checked]")).toBe(
      "1",
    );
    selector.value = "1";
    selector.dispatchEvent(new Event("change", { bubbles: true }));
    expect(
      form.querySelector<HTMLInputElement>(
        '[name="export_fields[1][name][checked]"][type="checkbox"]',
      )!.checked,
    ).toBe(true);
    expect(
      form.querySelector<HTMLInputElement>(
        '[name="export_fields[1][email][checked]"]',
      )!.checked,
    ).toBe(false);
  });

  it("submits formatting choices and supports opting out of remembering them", () => {
    expect(new FormData(form).get("formatting[headings]")).toBe("handles");
    const labels = form.querySelector('[data-export-format-value="labels"]')!;
    labels.dispatchEvent(new Event("craft-toggle", { bubbles: true }));
    expect(new FormData(form).getAll("formatting[headings]")).toEqual([
      "labels",
    ]);
    expect(form.querySelector("[data-export-format-value][active]")).toBe(
      labels,
    );
    expect(new FormData(form).get("rememberFormatting")).toBe("1");
    form.querySelector<HTMLInputElement>(
      '[name="rememberFormatting"]',
    )!.checked = false;
    expect(new FormData(form).has("rememberFormatting")).toBe(false);
  });
});
