export function bindExportFormatting(root: ParentNode = document): void {
  root.addEventListener("craft-toggle", (event) => {
    if (!(event.target instanceof HTMLElement)) return;
    const selected = event.target.dataset.exportFormatValue;
    const field = event.target.closest("[data-export-format-choice]");
    const input = field?.querySelector<HTMLInputElement>(
      'input[type="hidden"]',
    );
    if (!field || !input || !selected || selected === input.value) return;

    input.value = selected;
    for (const button of field.querySelectorAll<HTMLElement>(
      "[data-export-format-value]",
    )) {
      button.toggleAttribute(
        "active",
        button.dataset.exportFormatValue === selected,
      );
    }
    input.dispatchEvent(new Event("change", { bubbles: true }));
  });
}
