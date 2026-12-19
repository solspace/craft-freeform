import { afterEach, expect, it } from "vitest";
import { attachProfileFormats } from "./profile-formats";

afterEach(() => document.body.replaceChildren());

function mount() {
  document.body.innerHTML = `<select id="profileId"><option value="1">All formats</option><option value="2">CSV only</option><option value="3">JSON only</option></select><div data-export-profile-formats><craft-select-rich id="fileType" value="csv"><craft-select-invoker slot="input"></craft-select-invoker></craft-select-rich><template data-export-file-icon="csv"><craft-icon name="file-csv"></craft-icon></template></div>`;
  const container = document.querySelector<HTMLElement>(
    "[data-export-profile-formats]",
  )!;
  container.dataset.exportProfileFormats = JSON.stringify({
    1: { excel: "Excel", csv: "CSV", json: "JSON", xml: "XML", text: "Text" },
    2: { csv: "CSV" },
    3: { json: "JSON" },
  });
  container.dataset.exportFormatPlaceholder = "Choose a file type";
  attachProfileFormats(container);
  const profile = document.querySelector<HTMLSelectElement>("#profileId")!;
  const fileType = document.querySelector("#fileType")!;
  Object.defineProperty(fileType, "value", {
    get: () => fileType.querySelector("[selected]")?.getAttribute("value"),
  });
  return {
    fileType,
    value: () => fileType.querySelector("[selected]")?.getAttribute("value"),
    options: () =>
      Array.from(fileType.querySelectorAll("craft-option"), (option) =>
        option.getAttribute("value"),
      ),
    select(id: string) {
      profile.value = id;
      profile.dispatchEvent(new Event("change"));
    },
  };
}

it("preserves an allowed file type and only displays formats for the selected profile", () => {
  const f = mount();
  expect(f.value()).toBe("csv");
  expect(f.fileType.querySelector("craft-select-invoker")).not.toBeNull();
  f.select("2");
  expect(f.value()).toBe("csv");
  expect(f.options()).toEqual(["", "csv"]);
  expect(
    f.fileType
      .querySelector("craft-option[value=csv] craft-icon")
      ?.getAttribute("name"),
  ).toBe("file-csv");
});

it("requires a new choice when the previous file type is disallowed", () => {
  const f = mount();
  f.select("3");
  expect(f.value()).toBe("");
  expect(f.fileType.querySelector("[selected]")?.textContent).toBe(
    "Choose a file type",
  );
  expect(f.options()).toEqual(["", "json"]);
});

it("restores all formats when returning to an unrestricted profile", () => {
  const f = mount();
  f.select("2");
  f.select("1");
  expect(f.options()).toEqual(["", "excel", "csv", "json", "xml", "text"]);
  expect(f.value()).toBe("csv");
});

it("does not offer formats when the selected profile is unavailable", () => {
  const f = mount();
  f.select("missing");
  expect(f.value()).toBe("");
  expect(f.options()).toHaveLength(1);
});
