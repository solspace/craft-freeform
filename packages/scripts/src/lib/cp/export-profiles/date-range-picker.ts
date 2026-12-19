import {
  type DateTimePickerConfig,
  mountDateTimePicker,
} from "../../../../../frontend/core/src/datetime/picker";

export function attachDateRangePicker(
  input: HTMLInputElement,
  label: string,
  labels: DateTimePickerConfig["labels"] = {},
): void {
  const control = input.closest("craft-input") ?? input;
  const container = control.parentElement;
  if (!container || container.classList.contains("ff-export-date-control")) {
    return;
  }

  const group = document.createElement("div");
  group.classList.add("ff-export-date-control");
  group.slot = control.slot;
  control.before(group);
  control.removeAttribute("slot");
  const button = document.createElement("craft-button");
  button.setAttribute("type", "button");
  button.setAttribute("variant", "fill");
  button.setAttribute("icon", "calendar");
  button.setAttribute("aria-label", label);
  group.append(control, button);

  const picker = mountDateTimePicker(input, {
    appearance: "control-panel",
    format: "Y-m-d",
    enableTime: false,
    openOnFocus: false,
    labels,
  });

  button.addEventListener("click", () => {
    picker.open();
    picker.focus();
  });
}
