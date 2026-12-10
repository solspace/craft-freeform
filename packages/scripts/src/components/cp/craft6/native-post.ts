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
  const purgeReplies = document
    .getElementById("purgeSavedReplies")
    ?.closest("craft-switch");
  const retention = document.getElementById(
    "emailReplyRetentionDays",
  ) as HTMLSelectElement | null;
  const retentionOff = document.getElementById(
    "emailReplyRetentionOff",
  ) as HTMLInputElement | null;
  if (
    !settings ||
    !allowReplies ||
    !purgeReplies ||
    !retention ||
    !retentionOff
  )
    return;

  const updateRetention = () => {
    retention.disabled = !purgeReplies.hasAttribute("checked");
    retentionOff.disabled = !retention.disabled;
  };

  const updateReplies = () => {
    settings.disabled = !allowReplies.hasAttribute("checked");
    purgeReplies.toggleAttribute("disabled", settings.disabled);
  };

  // Craft reflects changes from its switch button onto the control.
  const observer = new MutationObserver(() => {
    updateReplies();
    updateRetention();
  });
  const options = { attributes: true, attributeFilter: ["checked"] };
  observer.observe(allowReplies, options);
  observer.observe(purgeReplies, options);

  retention.form?.addEventListener(
    "submit",
    (event) => {
      if (!retention.reportValidity()) {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    },
    true,
  );

  for (const button of settings.querySelectorAll<HTMLElement>(
    "[data-response-alias]",
  )) {
    button.addEventListener("click", () => {
      const input = document.getElementById(
        button.getAttribute("aria-controls") ?? "",
      ) as HTMLTextAreaElement | null;
      const alias = button.dataset.responseAlias;
      if (!input || !alias) return;

      const { selectionStart, selectionEnd } = input;
      input.focus();
      if (
        input.value.length - (selectionEnd - selectionStart) + alias.length <=
        input.maxLength
      ) {
        input.setRangeText(alias, selectionStart, selectionEnd, "end");
        input.dispatchEvent(new Event("input", { bubbles: true }));
      }
    });
  }
}, replySelector);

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
    if (window.Craft?.cp?.displayError) window.Craft.cp.displayError(message);
    else window.alert(message);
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
    if (window.Craft?.cp?.displayError) window.Craft.cp.displayError(message);
    else window.alert(message);
    button.disabled = false;
  }
});
