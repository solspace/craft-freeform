import { showCpError } from "@lib/cp/notices";
import { whenCpReady } from "@lib/cp/ready";

const selector = "[data-freeform-post-target]";
whenCpReady(() => {
  const target = document.querySelector<HTMLInputElement>(selector);
  if (target?.form && target.dataset.freeformPostTarget) {
    target.form.action = target.dataset.freeformPostTarget;
  }
}, selector);

const handleSelector = "[data-freeform-generate-handle]";
whenCpReady(() => {
  const form = document.querySelector(handleSelector)?.closest("form");
  if (!form) return;

  let generated = "";
  form.addEventListener("input", (event) => {
    const name = event.target;
    if (!(name instanceof HTMLInputElement) || name.name !== "name") return;
    const handle = form.querySelector<HTMLInputElement>("input[name=handle]");
    if (!handle) return;
    if (handle.value && handle.value !== generated) return;

    const words =
      name.value
        .normalize("NFD")
        .replace(/\p{M}/gu, "")
        .match(/[a-zA-Z0-9]+/g) ?? [];
    generated = words
      .map((word, index) => {
        const text = word === word.toUpperCase() ? word.toLowerCase() : word;
        const initial = text.charAt(0);
        return (
          (index === 0 ? initial.toLowerCase() : initial.toUpperCase()) +
          text.slice(1)
        );
      })
      .join("");
    handle.value = generated;
    handle.dispatchEvent(new Event("input", { bubbles: true }));
  });
}, handleSelector);

const replySelector = "[data-freeform-reply-settings]";
whenCpReady(() => {
  const settings = document.querySelector<HTMLFieldSetElement>(replySelector);
  const allowReplies = document
    .getElementById("allowEmailResponses")
    ?.closest("craft-switch");
  if (!settings || !allowReplies) return;

  // Craft reflects changes from its switch button onto the control.
  const observer = new MutationObserver(() => {
    settings.disabled = !allowReplies.hasAttribute("checked");
  });
  observer.observe(allowReplies, {
    attributes: true,
    attributeFilter: ["checked"],
  });
}, replySelector);

document.addEventListener("click", (event) => {
  if (!(event.target instanceof Element)) return;
  const button = event.target.closest<HTMLElement>("[data-response-alias]");
  const alias = button?.dataset.responseAlias;
  if (!button || !alias || button.closest("fieldset:disabled")) return;

  const control = document.getElementById(
    button.getAttribute("aria-controls") ?? "",
  );
  const input =
    control instanceof HTMLInputElement ||
    control instanceof HTMLTextAreaElement
      ? control
      : (control?.querySelector<HTMLInputElement | HTMLTextAreaElement>(
          "input, textarea",
        ) ??
        control?.shadowRoot?.querySelector<
          HTMLInputElement | HTMLTextAreaElement
        >("input, textarea"));
  if (!input || input.disabled || input.readOnly) return;

  const start = input.selectionStart ?? input.value.length;
  const end = input.selectionEnd ?? start;
  if (
    input.maxLength >= 0 &&
    input.value.length - (end - start) + alias.length > input.maxLength
  )
    return;
  input.focus();
  input.setRangeText(alias, start, end, "end");
  input.dispatchEvent(new Event("input", { bubbles: true, composed: true }));
});

let addingSample = false;
window.addEventListener("freeform:add-template-sample", async (event) => {
  if (addingSample || !(event instanceof CustomEvent)) return;

  const { sample, endpoint, tokenName, token, errorMessage } = event.detail;
  addingSample = true;
  let message = errorMessage;
  try {
    const response = await fetch(endpoint, {
      method: "POST",
      body: new URLSearchParams({ sample, [tokenName]: token }),
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
      },
    });
    const result = await response.json();
    if (!response.ok || result.errors?.length) {
      message = result.errors?.join("\n") || message;
      throw new Error(message);
    }
    window.location.reload();
  } catch {
    showCpError(message);
  } finally {
    addingSample = false;
  }
});

document.addEventListener("click", async (event) => {
  if (!(event.target instanceof Element)) return;
  const button = event.target.closest<HTMLButtonElement>(
    "[data-freeform-pinger-action]",
  );
  if (!button || button.disabled) return;

  const {
    freeformPingerAction,
    confirmMessage,
    errorMessage,
    tokenName,
    token,
  } = button.dataset;
  if (
    !freeformPingerAction ||
    !tokenName ||
    !token ||
    !confirmMessage ||
    !window.confirm(confirmMessage)
  )
    return;

  button.disabled = true;
  let message = errorMessage ?? "";
  try {
    const response = await fetch(freeformPingerAction, {
      method: "POST",
      body: new URLSearchParams({ [tokenName]: token }),
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
      },
    });
    const result = await response.json();
    if (!response.ok || !result.success) {
      message = result.error || message;
      throw new Error(message);
    }
    window.location.reload();
  } catch {
    showCpError(message);
    button.disabled = false;
  }
});
