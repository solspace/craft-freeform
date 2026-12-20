import { getCpNotices, showCpError } from "@lib/cp/notices";
import { whenCpReady } from "@lib/cp/ready";
import "@lib/cp/form-template-filters";

const selector = "[data-freeform-record-list]";
whenCpReady(() => {
  const list = document.querySelector(selector);
  const deleteDialog = document.querySelector("[data-template-delete-dialog]");
  let pending = false;
  let deletion;

  async function submit(action, confirmed = false) {
    if (pending || deleteDialog?.open) return;
    const {
      url,
      id,
      deleteRecord,
      confirmMessage,
      errorMessage,
      successMessage,
    } = action;

    const row = Array.from(list.querySelectorAll("tbody tr")).find(
      (candidate) => candidate.dataset.id === String(id),
    );
    if (!row) return;
    const trigger = row.querySelector(
      "[data-record-menu] [slot=invoker], [data-record-delete]",
    );

    if (confirmMessage && !confirmed) {
      if (deleteDialog) {
        deletion = { action, trigger };
        deleteDialog.querySelector(
          "[data-template-delete-message]",
        ).textContent = confirmMessage;
        deleteDialog.open = true;
        return;
      }
      if (!window.confirm(confirmMessage)) return;
    }

    pending = true;
    row.setAttribute("aria-busy", "true");
    if (trigger) trigger.disabled = true;
    let message = errorMessage;
    try {
      const body = new URLSearchParams(
        new FormData(list.querySelector("form[data-record-action-csrf]")),
      );
      body.set("id", id);
      const response = await fetch(url, {
        method: "POST",
        credentials: "same-origin",
        body,
        headers: {
          Accept: "application/json",
          "X-Requested-With": "XMLHttpRequest",
        },
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        message = result.message || errorMessage;
        throw new Error(message);
      }
      if (!deleteRecord) {
        window.location.reload();
        return;
      }

      row.remove();
      updateTemplates();
      if (successMessage) getCpNotices()?.displayNotice?.(successMessage);
      if (!list.querySelector("tbody tr")) {
        const empty = document.getElementById(list.dataset.recordEmpty);
        list.hidden = true;
        if (empty) {
          empty.hidden = false;
          empty.classList.remove("hidden");
          empty.querySelector("a, button, craft-button")?.focus();
        }
      } else {
        const next = list.querySelector(
          "tbody tr:not([hidden]) :is([slot=invoker], [data-record-delete])",
        );
        (next ?? document.getElementById("ff-template-search"))?.focus();
      }
    } catch {
      showCpError(message);
    } finally {
      pending = false;
      row.removeAttribute("aria-busy");
      if (trigger) trigger.disabled = false;
    }
  }

  deleteDialog
    ?.querySelector("[data-template-delete-cancel]")
    .addEventListener("click", () => {
      deleteDialog.open = false;
      deletion?.trigger?.focus();
      deletion = undefined;
    });
  deleteDialog
    ?.querySelector("[data-template-delete-confirm]")
    .addEventListener("click", () => {
      if (!deleteDialog.open || !deletion) return;
      const { action } = deletion;
      deletion = undefined;
      deleteDialog.open = false;
      void submit(action, true);
    });

  window.addEventListener("freeform:record-action", (event) => {
    void submit(event.detail);
  });

  list.addEventListener("click", (event) => {
    const action = event.target.closest("[data-record-delete]");
    if (action) void submit(action.dataset);
  });
}, selector);

document.addEventListener("click", (event) => {
  const trigger = event.target.closest?.("[data-template-usage-open]");
  if (!trigger) return;
  const template = document.getElementById(trigger.dataset.templateUsageOpen);
  if (!(template instanceof HTMLTemplateElement)) return;

  const content = template.content.cloneNode(true);
  const close = content.querySelector("[data-template-usage-close]");
  const slideout = new Craft.Slideout(content, {
    autoOpen: false,
    triggerElement: trigger,
  });
  close.addEventListener("click", () => slideout.close());
  slideout.on("close", () => slideout.destroy());
  slideout.open();
});

const collator = new Intl.Collator(document.documentElement.lang || undefined, {
  numeric: true,
  sensitivity: "base",
});
const normalize = (text) =>
  text
    .toLocaleLowerCase()
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .replace(/[‘’]/g, "'");
const identifier = (row) =>
  row.querySelector(".ff-notification-filename-cell code")?.textContent ?? "";

function updateTemplates() {
  const input = document.getElementById("ff-template-search");
  const orderControl = document.getElementById("ff-template-sort");
  const table = document.getElementById("templates");
  const body = table?.tBodies?.[0];
  if (!input || !orderControl || !body) return;

  let status = table.nextElementSibling;
  if (!status?.classList.contains("ff-template-search-status")) {
    status = document.createElement("p");
    status.className = "ff-template-search-status light";
    status.setAttribute("role", "status");
    table.after(status);
  }

  const [field, direction] = (orderControl.value || "name:asc").split(":");
  const order = direction === "desc" ? -1 : 1;
  const key = field === "identifier" ? identifier : (row) => row.dataset.name;
  const rows = Array.from(body.rows);
  const sorted = rows
    .slice()
    .sort(
      (left, right) =>
        order * collator.compare(key(left), key(right)) ||
        collator.compare(identifier(left), identifier(right)),
    );
  if (sorted.some((row, index) => row !== rows[index])) body.append(...sorted);

  const query = input.querySelector("input")?.value ?? input.value ?? "";
  const terms = normalize(query).trim().split(/\s+/).filter(Boolean);
  const storage = document.getElementById("ff-template-storage")?.value;
  let matches = 0;
  for (const row of rows) {
    const description =
      row.querySelector(".ff-notification-description-cell")?.textContent ?? "";
    const wrapper =
      row.querySelector("[data-template-wrapper-name]")?.textContent ?? "";
    const pdfNames =
      row.querySelector("[data-template-pdf-names]")?.textContent ?? "";
    const heading =
      row.querySelector(".ff-notification-name-cell")?.textContent ??
      row.dataset.name ??
      "";
    const id = row
      .querySelector(".ff-notification-id-cell")
      ?.textContent.trim();
    const text = normalize(
      `${heading} ${id ? `#${id}` : ""} ${identifier(row)} ${description} ${wrapper} ${pdfNames}`,
    );
    row.hidden =
      (storage && row.dataset.storage !== storage) ||
      !terms.every((term) => text.includes(term));
    if (!row.hidden) matches++;
  }
  input.closest("#ff-template-tools").hidden = rows.length === 0;
  status.textContent = rows.length && !matches ? input.dataset.noResults : "";
}

// Craft can replace the toolbar independently from the table during page setup.
document.addEventListener("input", (event) => {
  if (event.target.closest?.("#ff-template-search")) updateTemplates();
});
document.addEventListener("change", (event) => {
  if (
    event.target.closest?.(
      "#ff-template-search, #ff-template-sort, #ff-template-storage",
    )
  ) {
    updateTemplates();
  }
});
window.addEventListener("pageshow", updateTemplates);
whenCpReady(
  updateTemplates,
  "body:has(#ff-template-search):has(#templates tbody)",
);
