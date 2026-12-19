export function attachProfileFormats(container: HTMLElement): void {
  const profile = document.querySelector<HTMLSelectElement>("#profileId");
  const fileType = container.querySelector<HTMLElement & { value: string }>(
    "craft-select-rich#fileType",
  );
  if (!profile || !fileType) return;

  const formats: Record<string, Record<string, string>> = JSON.parse(
    container.dataset.exportProfileFormats || "{}",
  );
  const icons = new Map(
    Array.from(
      container.querySelectorAll<HTMLTemplateElement>(
        "[data-export-file-icon]",
      ),
      (template) => [template.dataset.exportFileIcon, template.content],
    ),
  );
  const update = () => {
    const selected = fileType.value ?? fileType.getAttribute("value");
    const options = Object.entries(formats[profile.value] || {});
    const next = options.some(([value]) => value === selected) ? selected : "";
    fileType.querySelectorAll(":scope > craft-option").forEach((option) => {
      option.remove();
    });
    fileType.append(
      ...[
        ["", container.dataset.exportFormatPlaceholder ?? ""],
        ...options,
      ].map(([value, label]) => {
        const option = document.createElement("craft-option");
        option.setAttribute("value", value);
        option.toggleAttribute("selected", value === next);
        const row = document.createElement("span");
        row.className = "ff-export-option-label";
        const icon = icons.get(value);
        if (icon) row.append(icon.cloneNode(true));
        row.append(label);
        option.append(row);
        return option;
      }),
    );
    if (fileType.matches(":defined")) fileType.value = next ?? "";
  };
  profile.addEventListener("change", update);
  update();
}
