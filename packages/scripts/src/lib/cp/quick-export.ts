import { bindExportFormatting } from "./export-profiles/formatting";

const boundForms = new WeakSet<HTMLFormElement>();

/** Keep form-specific fields out of the POST while retaining their selections. */
export function bindQuickExportFields(form: HTMLFormElement): void {
  if (boundForms.has(form)) return;
  const selector = form.querySelector<HTMLElement & { value: string }>(
    '[name="form_id"]',
  );
  if (!selector) return;
  boundForms.add(form);
  bindExportFormatting(form);

  const lists = Array.from(
    form.querySelectorAll<HTMLElement>(".form-field-list"),
  );
  const fieldInputs = (list: HTMLElement) =>
    Array.from(
      list.querySelectorAll<HTMLInputElement>('input[type="checkbox"]'),
    );
  const update = () => {
    for (const list of lists) {
      const hidden = list.dataset.id !== selector.value;
      list.hidden = hidden;
      list.classList.toggle("hidden", hidden);
      for (const input of list.querySelectorAll<HTMLInputElement>("input")) {
        input.disabled = hidden;
      }
      const checkboxes = fieldInputs(list);
      const selectedCount = checkboxes.filter((input) => input.checked).length;
      const action = list.querySelector<HTMLElement>(
        "[data-export-field-selection]",
      );
      if (action) {
        const allSelected =
          checkboxes.length > 0 && selectedCount === checkboxes.length;
        const label = allSelected
          ? action.dataset.deselectLabel
          : action.dataset.selectLabel;
        if (label && action.textContent !== label) action.textContent = label;
      }
      const count = list.querySelector<HTMLElement>(
        "[data-export-field-count]",
      );
      if (count) {
        count.textContent = (count.dataset.countLabel || "")
          .replace("{count}", String(selectedCount))
          .replace("{total}", String(checkboxes.length));
      }
    }
  };

  selector.addEventListener("change", update);
  form.addEventListener("change", (event) => {
    if (event.target !== selector) update();
  });
  form.addEventListener("click", (event) => {
    if (!(event.target instanceof Element)) return;
    const button = event.target.closest<HTMLElement>(
      "[data-export-field-selection]",
    );
    const list = button?.closest<HTMLElement>(".form-field-list");
    if (!button || !list || list.hidden) return;
    const checkboxes = fieldInputs(list);
    const selectAll = checkboxes.some((checkbox) => !checkbox.checked);
    for (const checkbox of checkboxes) {
      checkbox.checked = selectAll;
    }
    update();
  });
  update();
  if (selector.localName === "craft-select-rich") {
    // The export slideout binds its detached markup before Craft reads the options.
    requestAnimationFrame(update);
  }
}
