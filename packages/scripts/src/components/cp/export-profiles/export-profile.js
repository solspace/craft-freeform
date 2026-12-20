import { attachExportChecklist } from "@lib/cp/export-profiles/checklist";
import { attachDateRangePicker } from "@lib/cp/export-profiles/date-range-picker";
import { bindExportFormatting } from "@lib/cp/export-profiles/formatting";
import { attachProfileFormats } from "@lib/cp/export-profiles/profile-formats";
import { whenCpReady } from "@lib/cp/ready";

import { initDigestSchedules } from "../settings/digest-schedule";

whenCpReady(initDigestSchedules, "[data-digest-schedule]");
whenCpReady(bindExportFormatting, "[data-export-format-choice]");

whenCpReady(() => {
  document
    .querySelectorAll("[data-export-checklist]")
    .forEach(attachExportChecklist);
}, "[data-export-checklists-ready]");

whenCpReady(() => {
  document
    .querySelectorAll("[data-export-profile-formats]")
    .forEach(attachProfileFormats);
  const range = document.querySelector("#date-range");
  const pickerLabels = JSON.parse(range?.dataset.pickerLabels || "{}");
  range?.querySelectorAll("[data-export-range-picker]").forEach((input) => {
    attachDateRangePicker(input, input.dataset.exportRangePicker, pickerLabels);
  });

  const fields = document.querySelector("#field-settings tbody");
  if (!fields) return;

  let moving;
  for (const row of fields.rows) {
    const handle = row.querySelector(".move");
    if (!handle) continue;
    handle.draggable = true;
    handle.tabIndex = 0;
    handle.addEventListener("keydown", (event) => {
      if (event.key !== "ArrowUp" && event.key !== "ArrowDown") return;
      const other =
        event.key === "ArrowUp"
          ? row.previousElementSibling
          : row.nextElementSibling;
      if (!other) return;

      event.preventDefault();
      if (event.key === "ArrowUp") other.before(row);
      else other.after(row);
      handle.focus();
    });
    handle.addEventListener("dragstart", (event) => {
      moving = row;
      event.dataTransfer.setData("text/plain", row.rowIndex);
      event.dataTransfer.effectAllowed = "move";
    });
    handle.addEventListener("dragend", () => {
      moving = undefined;
    });
  }

  fields.addEventListener("dragover", (event) => {
    if (moving && event.target.closest("tr")) event.preventDefault();
  });
  fields.addEventListener("drop", (event) => {
    const row = event.target.closest("tr");
    if (!moving || !row || moving === row) return;
    event.preventDefault();
    if (moving.rowIndex < row.rowIndex) row.after(moving);
    else row.before(moving);
    moving = undefined;
  });
}, "[data-freeform-post-target]");
