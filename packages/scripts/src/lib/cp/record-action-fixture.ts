import { readFileSync } from "node:fs";
import { vi } from "vitest";
import { craftRequestFixture, jsonResponse } from "./request-fixture";

const script = readFileSync(
  "src/components/cp/notifications/index.js",
  "utf8",
).replace(/^import[^\n]*\n/gm, "");

export function recordActionFixture(type: string) {
  const list = document.querySelector("[data-freeform-record-list]")!;
  list.insertAdjacentHTML(
    "afterbegin",
    `<form hidden data-record-action-csrf>
    <input name="${craftRequestFixture.csrfTokenName}" value="${craftRequestFixture.csrfTokenValue}">
  </form>`,
  );
  const rows = Array.from(list.querySelectorAll("tbody tr"));
  const request = vi.fn().mockResolvedValue(jsonResponse({ success: true }));
  const confirm = vi.fn().mockReturnValue(true);
  const notice = vi.fn();
  const error = vi.fn();
  const reload = vi.fn();
  const events = new EventTarget();
  const browser = {
    addEventListener: events.addEventListener.bind(events),
    location: { reload },
    Craft: { cp: { displayNotice: notice, displayError: error } },
    confirm,
  };
  new Function(
    "whenCpReady",
    "getCpNotices",
    "showCpError",
    "window",
    "fetch",
    script,
  )(
    (callback: () => void, selector: string) => {
      if (document.querySelector(selector)) callback();
    },
    () => browser.Craft.cp,
    error,
    browser,
    request,
  );
  const choose = async (action: string, index = 0) => {
    const deletion = action === "delete";
    events.dispatchEvent(
      new CustomEvent("freeform:record-action", {
        detail: {
          id: rows[index].getAttribute("data-id"),
          url: `/admin/freeform/notifications/${type}/${action}`,
          deleteRecord: deletion,
          confirmMessage: deletion ? "Delete template?" : undefined,
          errorMessage: "Could not update the template.",
          successMessage: deletion ? "Template deleted." : undefined,
        },
      }),
    );
    await Promise.resolve();
    await Promise.resolve();
    await Promise.resolve();
  };
  return { request, confirm, notice, error, reload, choose };
}
