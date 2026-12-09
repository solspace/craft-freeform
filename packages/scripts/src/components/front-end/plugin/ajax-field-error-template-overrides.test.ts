import { afterEach, describe, expect, it, vi } from "vitest";

import Freeform from "./freeform";

const setup = (html: string) => {
  vi.useFakeTimers();
  document.body.innerHTML = html;
  const form = document.querySelector("form")!;
  const freeform = new Freeform(form);
  freeform._handlers = [];
  vi.advanceTimersByTime(60);
  return { form, freeform };
};

afterEach(() => {
  vi.useRealTimers();
  document.body.innerHTML = "";
});

describe("AJAX field error template overrides", () => {
  it("keeps legends and option labels intact and clears the entire choice group's errors", () => {
    const { form, freeform } = setup(`
      <form data-freeform>
        <fieldset data-field-container="choices" data-field-error-id="choices-error">
          <legend id="choices-legend">Preferences</legend>
          <p id="choices-help">Choose your preferences</p>
          <div><label><input type="checkbox" name="choices[]" value="one" aria-describedby="choices-help">First</label></div>
          <div><label><input type="checkbox" name="choices[]" value="two" aria-describedby="choices-help">Second</label></div>
        </fieldset>
        <div data-field-container="other" data-field-error-id="other-error"><input name="other"></div>
      </form>
    `);
    freeform._renderFieldErrors(
      { choices: ["Required"], other: ["Required"] },
      `
      <form><fieldset data-field-container="choices"><legend class="error-label">Preferences</legend>
      <ul id="choices-error"><li>Required</li></ul></fieldset></form>
    `,
    );
    const inputs = form.querySelectorAll<HTMLInputElement>(
      'input[name="choices[]"]',
    );
    expect(
      form.querySelector("legend")?.classList.contains("error-label"),
    ).toBe(true);
    for (const input of inputs) {
      expect(input.getAttribute("aria-invalid")).toBe("true");
      expect(input.getAttribute("aria-describedby")).toBe(
        "choices-help choices-error",
      );
    }
    inputs[0].checked = true;
    inputs[0].dispatchEvent(new Event("change"));
    for (const input of inputs) {
      expect(input.hasAttribute("aria-invalid")).toBe(false);
      expect(input.getAttribute("aria-describedby")).toBe("choices-help");
    }
    expect(
      form.querySelector("legend")?.classList.contains("error-label"),
    ).toBe(false);
    expect(form.querySelector("#choices-error")).toBeNull();
    expect(form.querySelector("#other-error")).not.toBeNull();
    expect(form.querySelectorAll("fieldset label")).toHaveLength(2);
  });
  it("keeps search-only address fields hidden and puts errors on the visible lookup until the required components are filled", () => {
    const { form, freeform } = setup(
      '<form data-freeform><div data-field-container="location" data-field-error-id="location-error"><div data-freeform-location="{}"><input name="location[search]" data-freeform-location-search><div data-freeform-location-components hidden><input name="location[line1]" data-location-required><input name="location[city]" data-location-required></div></div></div></form>',
    );
    const search = form.querySelector<HTMLInputElement>(
      '[name="location[search]"]',
    )!;
    const group = form.querySelector<HTMLElement>(
      "[data-freeform-location-components]",
    )!;
    freeform._renderFieldErrors(
      { location: ["Please enter an address"] },
      '<form><div data-field-container="location"><div data-freeform-location="{}"><input name="location[search]" data-freeform-location-search class="input-error"><div data-freeform-location-components hidden><input name="location[line1]" data-location-required><input name="location[city]" data-location-required></div></div><ul id="location-error" class="text-danger"><li>Please enter an address</li></ul></div></form>',
    );
    expect(group.hidden).toBe(true);
    expect(form.querySelectorAll("[aria-invalid=true]")).toHaveLength(1);
    expect(search.getAttribute("aria-invalid")).toBe("true");
    expect(search.classList.contains("freeform-has-errors")).toBe(true);
    expect(search.classList.contains("input-error")).toBe(true);
    expect(form.querySelector("[data-field-errors]")?.className).toBe(
      "text-danger",
    );
    expect(search.getAttribute("aria-describedby")).toBe("location-error");
    search.value = "123 Main";
    search.dispatchEvent(new Event("change"));
    expect(search.getAttribute("aria-invalid")).toBe("true");
    for (const input of group.querySelectorAll<HTMLInputElement>("input"))
      input.value = "Filled by selection";
    search.dispatchEvent(new Event("change"));
    expect(search.hasAttribute("aria-invalid")).toBe(false);
    expect(search.classList.contains("freeform-has-errors")).toBe(false);
    expect(search.classList.contains("input-error")).toBe(false);
    expect(form.querySelector("[data-field-errors]")).toBeNull();
    expect(group.hidden).toBe(true);
  });
  it("keeps errors on remaining missing components and clears them all before another submit", () => {
    const { form, freeform } = setup(
      '<form data-freeform><div data-field-container="location" data-field-error-id="location-error"><div data-freeform-location="{}"><input name="location[line1]" data-location-required><input name="location[city]" data-location-required></div></div></form>',
    );
    freeform._renderFieldErrors({ location: ["Complete the address"] });
    const street = form.querySelector<HTMLInputElement>(
      '[name="location[line1]"]',
    )!;
    const city = form.querySelector<HTMLInputElement>(
      '[name="location[city]"]',
    )!;
    street.value = "123 Main";
    street.dispatchEvent(new Event("change"));
    expect(street.hasAttribute("aria-invalid")).toBe(false);
    expect(city.getAttribute("aria-invalid")).toBe("true");
    expect(form.querySelector("[data-field-errors]")).not.toBeNull();
    freeform._removeMessages();
    expect(form.querySelectorAll("[aria-invalid]")).toHaveLength(0);
    expect(form.querySelectorAll(".freeform-has-errors")).toHaveLength(0);
    expect(form.querySelector("[data-field-errors]")).toBeNull();
  });
  it("highlights the visible inputs of an empty Location and clears their errors together", () => {
    const { form, freeform } = setup(
      '<form data-freeform><div data-field-container="location" data-field-error-id="location-error"><div data-freeform-location="{}"><input name="location[search]"><div><input name="location[line1]"></div><div><input name="location[city]"></div><input type="hidden" name="location[state]"></div></div><div data-field-container="other"><input name="other"></div></form>',
    );
    freeform._renderFieldErrors({
      location: ["Required"],
      other: ["Required"],
    });
    expect(
      form.querySelectorAll("[data-freeform-location] [aria-invalid=true]"),
    ).toHaveLength(3);
    expect(
      form.querySelector("[type=hidden]")?.hasAttribute("aria-invalid"),
    ).toBe(false);
    const city = form.querySelector<HTMLInputElement>(
      '[name="location[city]"]',
    )!;
    city.value = "Winnipeg";
    city.dispatchEvent(new Event("change"));
    expect(
      form.querySelectorAll("[data-freeform-location] [aria-invalid]"),
    ).toHaveLength(0);
    expect(
      form.querySelector("[data-field-container=location] [data-field-errors]"),
    ).toBeNull();
    expect(
      form.querySelector("[name=other]")?.getAttribute("aria-invalid"),
    ).toBe("true");
  });

  it("uses template error styles only on missing selected Location components", () => {
    const html = (error: boolean) =>
      `<form data-freeform><div data-field-container="location" data-field-error-id="location-error"><div data-freeform-location="{}"><input name="location[search]" class="input"><input name="location[line1]" data-location-required value="123 Main" class="input"><div><input name="location[city]" data-location-required class="input${error ? " input-error" : ""}"></div><input name="location[line2]" class="input"></div>${error ? '<ul id="location-error" class="errors"><li>City required</li></ul>' : ""}</div></form>`;
    const { form, freeform } = setup(html(false));
    freeform._renderFieldErrors({ location: ["City required"] }, html(true));
    const city = form.querySelector<HTMLInputElement>(
      '[name="location[city]"]',
    )!;
    expect(city.classList.contains("input-error")).toBe(true);
    expect(city.getAttribute("aria-describedby")).toBe("location-error");
    expect(form.querySelectorAll("[aria-invalid=true]")).toHaveLength(1);
    expect(
      form
        .querySelector('[name="location[line1]"]')
        ?.hasAttribute("aria-invalid"),
    ).toBe(false);
    city.value = "Winnipeg";
    city.dispatchEvent(new Event("change"));
    expect(city.classList.contains("input-error")).toBe(false);
    expect(form.querySelectorAll("[aria-invalid]")).toHaveLength(0);
  });

  it("uses the server-rendered field error styling without replacing the input", () => {
    const { form, freeform } = setup(
      '<form data-freeform><div data-field-container="email" data-field-error-id="email-error" class="base"><label class="base-label"><input name="email" value="typed@example.com" class="base-input rounded" aria-describedby="email-instructions"></label><span id="email-instructions">Instructions</span></div></form>',
    );
    const input = form.querySelector("input")!;
    input.classList.add("client-added");
    input.value = "changed@example.com";

    const responseHtml =
      '<form><div data-field-container="email" class="base invalid-container"><label class="base-label invalid-label"><input name="email" class="rounded border-red-500 md:text-red-600"></label><ul id="email-error" class="mt-1 text-sm text-red-600" role="alert" data-design="custom"><li>Required</li></ul></div></form>';
    freeform._renderFieldErrors({ email: ["Required"] }, responseHtml);

    const error = form.querySelector<HTMLElement>("[data-field-errors]")!;
    expect(error.className).toBe("mt-1 text-sm text-red-600");
    expect(error.getAttribute("role")).toBe("alert");
    expect(error.getAttribute("data-design")).toBe("custom");
    expect(error.id).toBe("email-error");
    expect(error.textContent).toBe("Required");
    expect(
      form
        .querySelector('[data-field-container="email"]')
        ?.classList.contains("invalid-container"),
    ).toBe(true);
    expect(
      form.querySelector("label")?.classList.contains("invalid-label"),
    ).toBe(true);
    expect(input.classList.contains("base-input")).toBe(false);
    expect(input.classList.contains("border-red-500")).toBe(true);
    expect(input.classList.contains("md:text-red-600")).toBe(true);
    expect(input.classList.contains("client-added")).toBe(true);
    expect(input.value).toBe("changed@example.com");
    expect(input.getAttribute("aria-invalid")).toBe("true");
    expect(input.getAttribute("aria-describedby")).toBe(
      "email-instructions email-error",
    );

    input.dispatchEvent(new Event("change"));
    expect(form.querySelector("[data-field-errors]")).toBeNull();
    expect(
      form
        .querySelector('[data-field-container="email"]')
        ?.classList.contains("invalid-container"),
    ).toBe(false);
    expect(
      form.querySelector("label")?.classList.contains("invalid-label"),
    ).toBe(false);
    expect(input.classList.contains("base-input")).toBe(true);
    expect(input.classList.contains("border-red-500")).toBe(false);
    expect(input.classList.contains("client-added")).toBe(true);
    expect(input.getAttribute("aria-invalid")).toBeNull();
    expect(input.getAttribute("aria-describedby")).toBe("email-instructions");
  });

  it("highlights and focuses only the Repeater item returned as missing", () => {
    const { form, freeform } = setup(
      `<form data-freeform>
        <div data-field-type="repeater" data-field-container="attendees" data-field-error-id="live-error">
          <fieldset data-repeater-item="3"><input name="filled" value="Alex"></fieldset>
          <fieldset data-repeater-item="7"><input name="missing"></fieldset>
          <fieldset data-repeater-item="9"><input name="optional"></fieldset>
        </div>
      </form>`,
    );
    freeform._renderFieldErrors(
      { attendees: ["Enter another attendee"] },
      undefined,
      { attendees: ["7"] },
    );
    const missing = form.querySelector('[data-repeater-item="7"]')!;
    expect(form.querySelectorAll("[data-repeater-item-missing]")).toHaveLength(
      1,
    );
    expect(missing.getAttribute("aria-describedby")).toBe("live-error");
    expect(freeform._focusFirstError()).toBe(true);
    expect(document.activeElement).toBe(missing.querySelector("input"));
    freeform._removeMessages();
    expect(missing.hasAttribute("data-repeater-item-missing")).toBe(false);
    expect(missing.hasAttribute("aria-invalid")).toBe(false);
    expect(missing.hasAttribute("aria-describedby")).toBe(false);
  });

  it("uses Repeater error styles when the response generates new IDs", () => {
    const field = "attendees[rows][1][name]";
    const { form, freeform } = setup(
      `<form data-freeform>
        <div data-field-container="attendees" data-field-error-id="live-repeater-error">
          <div data-field-container="${field}" data-field-error-id="live-child-error">
            <input name="${field}" class="outline-gray-300">
          </div>
        </div>
      </form>`,
    );

    freeform._renderFieldErrors(
      { attendees: ["Review the highlighted fields"], [field]: ["Required"] },
      `<form>
        <div data-field-container="attendees" data-field-error-id="response-repeater-error">
          <div data-field-container="${field}" data-field-error-id="response-child-error">
            <input name="${field}" class="outline-red-600">
            <ul id="response-child-error" class="text-sm text-red-600"><li>Required</li></ul>
          </div>
          <ul id="response-repeater-error" class="text-sm text-red-600"><li>Review the highlighted fields</li></ul>
        </div>
      </form>`,
    );

    const input = form.querySelector("input")!;
    const childError = form.querySelector("#live-child-error");
    const repeaterError = form.querySelector("#live-repeater-error");
    expect(input.getAttribute("aria-describedby")).toBe("live-child-error");
    expect(input.classList.contains("outline-red-600")).toBe(true);
    expect(childError?.className).toBe("text-sm text-red-600");
    expect(childError?.textContent).toBe("Required");
    expect(repeaterError?.className).toBe("text-sm text-red-600");
    expect(repeaterError?.textContent).toBe("Review the highlighted fields");

    input.dispatchEvent(new Event("change"));
    expect(form.querySelector("#live-child-error")).toBeNull();
    expect(input.classList.contains("outline-gray-300")).toBe(true);
    expect(input.hasAttribute("aria-invalid")).toBe(false);
  });

  it("keeps existing JS class overrides and the fallback when server markup is unavailable", () => {
    const { form, freeform } = setup(
      '<form data-freeform><div data-field-container="name" data-field-error-id="name-error"><input name="name"></div></form>',
    );
    freeform.options.errorClassList = "js-error-class";
    freeform._renderFieldErrors(
      { name: ["Required"] },
      '<form><div data-field-container="name"><input name="name"><ul id="name-error" class="server-error-class"><li>Required</li></ul></div></form>',
    );
    expect(form.querySelector("[data-field-errors]")?.className).toBe(
      "js-error-class",
    );
    freeform._removeMessages();

    freeform._renderFieldErrors({ name: ["Still required"] });
    expect(form.querySelector("[data-field-errors]")?.className).toBe(
      "js-error-class",
    );
    expect(form.querySelector("input")?.getAttribute("aria-invalid")).toBe(
      "true",
    );
    freeform._removeMessages();
    expect(
      form.querySelector("input")?.getAttribute("aria-invalid"),
    ).toBeNull();
  });

  it("keeps error lists scoped to the submitted form", () => {
    const { form, freeform } = setup(
      '<form data-freeform><div data-field-container="name" data-field-error-id="name-error"><input name="name"></div></form><form><ul data-field-errors class="freeform-errors"><li>Other form</li></ul></form>',
    );
    freeform._renderFieldErrors({ name: ["Required"] });
    freeform._removeMessages();
    expect(form.querySelector("[data-field-errors]")).toBeNull();
    expect(document.querySelectorAll("[data-field-errors]")).toHaveLength(1);
  });
});
