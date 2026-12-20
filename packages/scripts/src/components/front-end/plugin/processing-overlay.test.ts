import { afterEach, describe, expect, it, vi } from "vitest";

import Freeform from "./freeform";

const setup = (display: string | null = "overlay") => {
  document.body.innerHTML = `<form data-freeform data-ajax ${display ? `data-processing-display="${display}"` : ""} data-processing-text="Sending…"><button type="submit" data-freeform-action="submit">Send</button><button type="submit" name="form_previous_page_button" data-freeform-action="back">Back</button></form>`;
  const form = document.querySelector("form")!;
  const freeform = new Freeform(form);
  freeform._handlers = [];
  vi.advanceTimersByTime(60);
  return { form, freeform };
};

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  document.body.innerHTML = "";
});

describe("processing overlay", () => {
  it("shows during submit validation and clears if submission is canceled", () => {
    vi.useFakeTimers();
    const { form } = setup();
    form.addEventListener("freeform-on-submit", (event) => {
      const overlay = form.querySelector(".freeform-processing-overlay");
      expect(overlay?.getAttribute("aria-hidden")).toBe("true");
      const status = form.querySelector("[data-freeform-processing-status]");
      expect(status?.getAttribute("role")).toBe("status");
      expect(status?.textContent).toBe("Sending…");
      expect(overlay?.textContent).toBe("Sending…");
      event.preventDefault();
    });

    form
      .querySelector<HTMLButtonElement>("[data-freeform-action=submit]")!
      .click();
    expect(form.querySelector(".freeform-processing-overlay")).toBeNull();
    expect(form.hasAttribute("data-freeform-overlay-active")).toBe(false);
  });

  it("does not show for Back or when the option is disabled", () => {
    vi.useFakeTimers();
    const { form } = setup();
    form.addEventListener("freeform-on-submit", (event) => {
      expect(form.querySelector(".freeform-processing-overlay")).toBeNull();
      event.preventDefault();
    });
    form
      .querySelector<HTMLButtonElement>("[data-freeform-action=back]")!
      .click();

    const disabled = setup(null);
    disabled.form.addEventListener("freeform-ajax-before-submit", (event) => {
      expect(
        disabled.form.querySelector(".freeform-processing-overlay"),
      ).toBeNull();
      event.preventDefault();
    });
    disabled.form
      .querySelector<HTMLButtonElement>("[data-freeform-action=submit]")!
      .click();
  });

  it("keeps None free of processing feedback while preventing repeat submits", () => {
    vi.useFakeTimers();
    const { form } = setup("none");
    const button = form.querySelector<HTMLButtonElement>(
      "[data-freeform-action=submit]",
    )!;
    const onSubmit = vi.fn((event: Event) => {
      expect(button.disabled).toBe(true);
      expect(button.textContent).toBe("Send");
      expect(button.classList.contains("freeform-processing")).toBe(false);
      expect(form.querySelector(".freeform-processing-overlay")).toBeNull();
      expect(
        form.querySelector("[data-freeform-processing-status]")?.textContent,
      ).toBe("");
      event.preventDefault();
    });
    form.addEventListener("freeform-on-submit", onSubmit);

    button.click();
    expect(onSubmit).toHaveBeenCalledOnce();
    expect(button.disabled).toBe(false);
    expect(button.textContent).toBe("Send");
  });

  it("clears the overlay when an AJAX submission is canceled", () => {
    vi.useFakeTimers();
    const { form, freeform } = setup();
    let beforeAjax = false;
    form.addEventListener("freeform-ajax-before-submit", (event) => {
      beforeAjax = true;
      expect(form.querySelector(".freeform-processing-overlay")).not.toBeNull();
      event.preventDefault();
    });

    freeform.lockSubmit();
    freeform._showProcessingOverlay();
    const button = form.querySelector<HTMLButtonElement>(
      "[data-freeform-action=submit]",
    )!;
    freeform._onSubmitAjax(new SubmitEvent("submit", { submitter: button }));
    expect(beforeAjax).toBe(true);
    expect(form.querySelector(".freeform-processing-overlay")).toBeNull();
  });

  it("centers the message in the visible part of a tall form as it scrolls", () => {
    vi.useFakeTimers();
    vi.stubGlobal("innerHeight", 800);
    const { form, freeform } = setup();
    let top = -400;
    let height = 2000;
    vi.spyOn(form, "getBoundingClientRect").mockImplementation(
      () => ({ top, bottom: top + height, height }) as DOMRect,
    );

    freeform._showProcessingOverlay();
    const overlay = form.querySelector<HTMLElement>(
      ".freeform-processing-overlay",
    )!;
    expect(
      overlay.style.getPropertyValue("--ff-processing-overlay-center-y"),
    ).toBe("800px");

    top = -600;
    window.dispatchEvent(new Event("scroll"));
    expect(
      overlay.style.getPropertyValue("--ff-processing-overlay-center-y"),
    ).toBe("1000px");

    top = -1800;
    window.dispatchEvent(new Event("resize"));
    expect(
      overlay.style.getPropertyValue("--ff-processing-overlay-center-y"),
    ).toBe("1900px");

    top = 100;
    height = 200;
    window.dispatchEvent(new Event("scroll"));
    expect(
      overlay.style.getPropertyValue("--ff-processing-overlay-center-y"),
    ).toBe("100px");
    freeform._hideProcessingOverlay();
  });
});
