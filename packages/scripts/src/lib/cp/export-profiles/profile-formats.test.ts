import { afterEach, expect, it } from "vitest";
import { attachProfileFormats } from "./profile-formats";

afterEach(() => document.body.replaceChildren());

function mount() {
  const allFormats = {
    excel: "Excel",
    csv: "CSV",
    json: "JSON",
    xml: "XML",
    text: "Text",
  };
  document.body.innerHTML = `<form><select id="profileId"><option value="1">All formats</option><option value="2">CSV only</option><option value="3">JSON only</option><option value="4">Unavailable</option></select>
    <div data-export-profile-formats>
      <div data-export-file-select><select id="fileType" name="fileType"><option value="">Choose a file type</option><option value="csv" selected>CSV</option></select></div>
      <craft-button-group data-export-file-types>${Object.entries(allFormats)
        .map(
          ([value, label]) =>
            `<craft-button data-export-file-type="${value}">${label}</craft-button>`,
        )
        .join("")}</craft-button-group>
      <p data-export-file-error hidden></p><p data-export-file-empty hidden></p>
    </div></form>`;
  const container = document.querySelector<HTMLElement>(
    "[data-export-profile-formats]",
  )!;
  container.dataset.exportProfileFormats = JSON.stringify({
    1: allFormats,
    2: { csv: "CSV" },
    3: { json: "JSON" },
  });
  attachProfileFormats(container);
  const profile = document.querySelector<HTMLSelectElement>("#profileId")!;
  const fileType = document.querySelector<HTMLSelectElement>("#fileType")!;
  const group = container.querySelector<HTMLElement>(
    "[data-export-file-types]",
  )!;
  const error = container.querySelector<HTMLElement>(
    "[data-export-file-error]",
  )!;
  return {
    fileType,
    group,
    error,
    options: () =>
      Array.from(group.children, (button) =>
        button.getAttribute("data-export-file-type"),
      ),
    select(id: string) {
      profile.value = id;
      profile.dispatchEvent(new Event("change"));
    },
    choose(value: string) {
      group
        .querySelector(`[data-export-file-type="${value}"]`)!
        .dispatchEvent(new Event("craft-toggle", { bubbles: true }));
    },
  };
}

it("preserves an allowed file type and only displays formats for the selected profile", () => {
  const formats = mount();
  expect(formats.fileType.value).toBe("csv");
  formats.select("2");
  expect(formats.fileType.value).toBe("csv");
  expect(formats.options()).toEqual(["csv"]);
  expect(formats.group.querySelector("[active]")?.textContent).toBe("CSV");
});

it("requires a new choice when the previous file type is disallowed", () => {
  const formats = mount();
  formats.select("3");
  expect(formats.fileType.value).toBe("");
  expect(formats.options()).toEqual(["json"]);
  expect(formats.fileType.checkValidity()).toBe(false);
  expect(formats.error.hidden).toBe(false);
  formats.choose("json");
  expect(formats.fileType.checkValidity()).toBe(true);
  expect(formats.error.hidden).toBe(true);
  expect(
    new FormData(document.querySelector("form")!).getAll("fileType"),
  ).toEqual(["json"]);
});

it("restores all formats when returning to an unrestricted profile", () => {
  const formats = mount();
  formats.select("2");
  formats.select("1");
  expect(formats.options()).toEqual(["excel", "csv", "json", "xml", "text"]);
  expect(formats.fileType.value).toBe("csv");
});

it("does not offer formats when the selected profile is unavailable", () => {
  const formats = mount();
  formats.select("4");
  expect(formats.fileType.value).toBe("");
  expect(formats.group.hidden).toBe(true);
  expect(formats.options()).toEqual([]);
});
