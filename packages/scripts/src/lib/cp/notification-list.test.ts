import { expect, it } from "vitest";
import { recordActionFixture } from "./record-action-fixture";
import { expectCpPost, jsonResponse } from "./request-fixture";

function fixture(type = "files", count = 1, withDialog = false) {
  document.body.innerHTML = `<div class="tablepane" data-freeform-record-list data-record-empty="notifications-empty"><table><tbody></tbody></table></div><div id="notifications-empty" data-notification-empty hidden><a href="/new">Create</a></div>`;
  const tbody = document.querySelector("tbody")!;
  for (let index = 0; index < count; ++index) {
    const row = document.createElement("tr");
    row.dataset.id =
      type === "files" ? `folder/template-${index}.twig` : String(index + 1);
    row.dataset.name = `Template ${index + 1}`;
    row.innerHTML = `<td data-record-menu><button slot="invoker">Actions</button></td>`;
    tbody.append(row);
  }
  if (withDialog) {
    document.body.insertAdjacentHTML(
      "beforeend",
      `
      <craft-dialog data-template-delete-dialog>
        <p data-template-delete-message></p>
        <button data-template-delete-cancel>Cancel</button>
        <button data-template-delete-confirm>Delete</button>
      </craft-dialog>`,
    );
  }
  return recordActionFixture(type);
}

it.each(["files", "database", "wrappers"])(
  "duplicates %s templates with the correct identity and reloads",
  async (type) => {
    const f = fixture(type);
    await f.choose("duplicate");
    expectCpPost(f.request, 1, `freeform/notifications/${type}/duplicate`, {
      id: type === "files" ? "folder/template-0.twig" : "1",
    });
    expect(f.reload).toHaveBeenCalledOnce();
  },
);

it("cancels deletion without sending a request", async () => {
  const f = fixture();
  f.confirm.mockReturnValue(false);
  await f.choose("delete");
  expect(f.request).not.toHaveBeenCalled();
  expect(document.querySelector("tbody tr")).not.toBeNull();
});

it("sends the original template only after confirming the modal", async () => {
  const f = fixture("files", 2, true);
  const modal = document.querySelector<HTMLElement & { open: boolean }>(
    "[data-template-delete-dialog]",
  )!;
  await f.choose("delete", 0);
  expect(modal.open).toBe(true);
  expect(
    modal.querySelector("[data-template-delete-message]")?.textContent,
  ).toBe("Delete template?");
  expect(f.confirm).not.toHaveBeenCalled();
  modal
    .querySelector<HTMLButtonElement>("[data-template-delete-cancel]")!
    .click();
  expect(modal.open).toBe(false);
  expect(f.request).not.toHaveBeenCalled();

  await f.choose("delete", 1);
  const confirm = modal.querySelector<HTMLButtonElement>(
    "[data-template-delete-confirm]",
  )!;
  confirm.click();
  confirm.click();
  await Promise.resolve();
  await Promise.resolve();
  expect(modal.open).toBe(false);
  expect(f.request).toHaveBeenCalledOnce();
  expectCpPost(f.request, 1, "freeform/notifications/files/delete", {
    id: "folder/template-1.twig",
  });
});

it("reveals the empty state only after the last successful deletion", async () => {
  const f = fixture("wrappers", 2);
  await f.choose("delete", 0);
  expect(
    document.querySelector<HTMLDivElement>("[data-notification-empty]")!.hidden,
  ).toBe(true);
  await f.choose("delete", 1);
  expect(document.querySelector("tbody tr")).toBeNull();
  expect(document.querySelector<HTMLDivElement>(".tablepane")!.hidden).toBe(
    true,
  );
  expect(
    document.querySelector<HTMLDivElement>("[data-notification-empty]")!.hidden,
  ).toBe(false);
});

it("keeps failed deletions visible and restores the action button", async () => {
  const f = fixture();
  f.request.mockRejectedValue(new Error("Network error"));
  await f.choose("delete");
  expect(document.querySelector("tbody tr")).not.toBeNull();
  expect(document.querySelector<HTMLButtonElement>("button")!.disabled).toBe(
    false,
  );
  expect(f.error).toHaveBeenCalledOnce();
});

it("ignores another action while a request is pending", async () => {
  const f = fixture();
  let complete!: (value: ReturnType<typeof jsonResponse>) => void;
  f.request.mockImplementation(
    () =>
      new Promise((resolve) => {
        complete = resolve;
      }),
  );
  const first = f.choose("duplicate");
  await f.choose("delete");
  expect(f.request).toHaveBeenCalledOnce();
  complete(jsonResponse({ success: true }));
  await first;
});

it("filters shared templates by storage and search without reloading", () => {
  document.body.innerHTML = `
    <div id="ff-template-tools">
      <input id="ff-template-search" data-no-results="No results found.">
      <select id="ff-template-storage">
        <option value="">All storage types</option>
        <option value="files">File</option>
        <option value="database">Database</option>
      </select>
      <select id="ff-template-sort"><option value="name:asc">Name</option></select>
    </div>
    <div data-freeform-record-list>
      <table id="templates"><tbody>
        <tr data-name="File alert" data-storage="files"><td>File alert</td><td><code>alert</code></td></tr>
        <tr data-name="Database alert" data-storage="database"><td>Database alert</td><td><code>alert</code></td></tr>
        <tr data-name="Follow-up" data-storage="database"><td>Follow-up</td><td><code>follow-up</code></td></tr>
      </tbody></table>
    </div>`;
  const { reload } = recordActionFixture("files");
  const storage = document.querySelector<HTMLSelectElement>(
    "#ff-template-storage",
  )!;
  const search = document.querySelector<HTMLInputElement>(
    "#ff-template-search",
  )!;
  const visibleNames = () =>
    Array.from(
      document.querySelectorAll<HTMLTableRowElement>("tbody tr:not([hidden])"),
      (row) => row.dataset.name,
    );
  const selectStorage = (value: string) => {
    storage.value = value;
    storage.dispatchEvent(new Event("change", { bubbles: true }));
  };

  expect(visibleNames()).toEqual(["Database alert", "File alert", "Follow-up"]);
  selectStorage("files");
  expect(visibleNames()).toEqual(["File alert"]);
  selectStorage("database");
  expect(visibleNames()).toEqual(["Database alert", "Follow-up"]);

  search.value = "File";
  search.dispatchEvent(new Event("input", { bubbles: true }));
  expect(visibleNames()).toEqual([]);
  expect(document.querySelector("[role=status]")?.textContent).toBe(
    "No results found.",
  );

  selectStorage("");
  expect(visibleNames()).toEqual(["File alert"]);
  expect(reload).not.toHaveBeenCalled();
});
