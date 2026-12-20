export function attachProfileFormats(container: HTMLElement): void {
  const profile = document.querySelector<HTMLElement & { value?: string }>(
    "#profileId",
  );
  const fileType =
    container.querySelector<HTMLSelectElement>("select#fileType");
  const selectWrapper = fileType?.closest<HTMLElement>(
    "[data-export-file-select]",
  );
  const group = container.querySelector<HTMLElement>(
    "[data-export-file-types]",
  );
  const error = container.querySelector<HTMLElement>(
    "[data-export-file-error]",
  );
  const empty = container.querySelector<HTMLElement>(
    "[data-export-file-empty]",
  );
  if (!profile || !fileType || !selectWrapper || !group || !error || !empty)
    return;

  const formats: Record<string, Record<string, string>> = JSON.parse(
    container.dataset.exportProfileFormats || "{}",
  );
  const buttons = Array.from(
    group.querySelectorAll<HTMLElement>("[data-export-file-type]"),
  );
  const placeholder = fileType.options[0].text;
  const syncSelection = () => {
    buttons.forEach((button) => {
      button.toggleAttribute(
        "active",
        button.dataset.exportFileType === fileType.value,
      );
    });
    if (fileType.value) error.hidden = true;
  };
  const update = () => {
    const previous = fileType.value;
    const profileId = profile.value ?? profile.getAttribute("value") ?? "";
    const available = Object.entries(formats[profileId] ?? {});
    const values = new Set(available.map(([value]) => value));
    fileType.replaceChildren(
      new Option(placeholder, ""),
      ...available.map(([value, label]) => new Option(label, value)),
    );
    fileType.value = values.has(previous) ? previous : "";
    group.replaceChildren(
      ...buttons.filter((button) =>
        values.has(button.dataset.exportFileType ?? ""),
      ),
    );
    group.hidden = !group.childElementCount;
    empty.hidden = !group.hidden;
    error.hidden = true;
    syncSelection();
  };

  group.addEventListener("craft-toggle", (event) => {
    const button = (event.target as Element).closest<HTMLElement>(
      "[data-export-file-type]",
    );
    if (!button || !group.contains(button)) return;
    fileType.value = button.dataset.exportFileType ?? "";
    fileType.dispatchEvent(new Event("change", { bubbles: true }));
  });
  fileType.addEventListener("change", syncSelection);
  fileType.addEventListener("invalid", (event) => {
    event.preventDefault();
    if (group.hidden) {
      profile.focus();
      return;
    }
    error.hidden = false;
    group.querySelector<HTMLElement>("craft-button")?.focus();
  });
  profile.addEventListener("change", update);

  fileType.required = true;
  selectWrapper.hidden = true;
  update();
}
