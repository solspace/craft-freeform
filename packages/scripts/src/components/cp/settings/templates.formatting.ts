type TemplateNameInput = HTMLElement & { value: string };

const selector = "#ff-clone-template";

window.addEventListener("freeform:choose-formatting-sample", (event) => {
  if (!(event instanceof CustomEvent)) return;
  const dialog = document.querySelector<HTMLDialogElement>(selector);
  const input = dialog?.querySelector<TemplateNameInput>(
    "[data-formatting-template-name]",
  );
  const sample = dialog?.querySelector("[data-formatting-sample-name]");
  const error = dialog?.querySelector<HTMLElement>(
    "[data-formatting-clone-error]",
  );
  const { template, name } = event.detail;
  if (!dialog || !input || !sample || !error || dialog.open) return;

  dialog.dataset.template = template;
  sample.textContent = name;
  input.value = (dialog.dataset.namePattern ?? "{name} Copy").replace(
    "{name}",
    () => name,
  );
  error.hidden = true;
  dialog.showModal();
  input.focus();
  input.shadowRoot?.querySelector("input")?.select();
});

export const loadFormattingTemplatesScript = (root: ParentNode): void => {
  const dialog = root.querySelector<HTMLDialogElement>(selector);
  const input = dialog?.querySelector<TemplateNameInput>(
    "[data-formatting-template-name]",
  );
  const error = dialog?.querySelector<HTMLElement>(
    "[data-formatting-clone-error]",
  );
  const submit = dialog?.querySelector<HTMLElement>(
    "[data-formatting-clone-submit]",
  );
  const cancel = dialog?.querySelector<HTMLElement>(
    "[data-formatting-clone-cancel]",
  );
  const { endpoint, tokenName, token } = dialog?.dataset ?? {};
  if (
    !dialog ||
    !input ||
    !error ||
    !submit ||
    !cancel ||
    !endpoint ||
    !tokenName ||
    !token
  )
    return;

  let pending = false;
  const showError = (message: string) => {
    error.textContent = message;
    error.hidden = false;
  };
  const clone = async () => {
    const template = dialog.dataset.template;
    if (!dialog.open || pending || !template) return;
    const name = input.value.trim();
    if (!/^[a-zA-Z0-9][a-zA-Z0-9 _-]{0,79}$/.test(name)) {
      showError(dialog.dataset.nameError ?? "");
      input.focus();
      return;
    }

    error.hidden = true;
    pending = true;
    submit.setAttribute("loading", "");
    cancel.setAttribute("disabled", "");
    let message = dialog.dataset.error ?? "";
    try {
      const response = await fetch(endpoint, {
        method: "POST",
        body: new URLSearchParams({ template, name, [tokenName]: token }),
        headers: {
          Accept: "application/json",
          "X-Requested-With": "XMLHttpRequest",
        },
      });
      const result = await response.json();
      if (response.status !== 201) {
        message = result.message || message;
        throw new Error(message);
      }
      window.location.reload();
    } catch {
      showError(message);
    } finally {
      pending = false;
      submit.removeAttribute("loading");
      cancel.removeAttribute("disabled");
    }
  };

  submit.addEventListener("click", clone);
  cancel.addEventListener("click", () => dialog.close());
  dialog.addEventListener("cancel", (event) => {
    if (pending) event.preventDefault();
  });
  input.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      void clone();
    }
  });
};
