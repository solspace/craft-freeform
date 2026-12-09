import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { getUploadRequirements } from "@editor/builder/tabs/layout/field-layout/field/cell/upload-requirements";
import { PropertyType } from "@ff-client/types/properties";
import template from "lodash/template";
import { afterEach, expect, it, vi } from "vitest";
import { selectSampleFile, selectSampleFiles } from "./sample-files";

afterEach(() => vi.restoreAllMocks());

it.each(["image", "pdf", "text"])(
  "previews a compatible %s fixture in both upload types without changing saved properties",
  (kind) => {
    const file = selectSampleFile([kind]);
    expect(file?.kind).toBe(kind);
    expect(file?.url).toBe(`data:${file?.mime};base64,${file?.data}`);
    expect(selectSampleFile([kind], 0.001)).toBeUndefined();
    for (const name of ["file-upload", "file-drag-n-drop"]) {
      const render = template(
        readFileSync(
          resolve(
            import.meta.dirname,
            "../../../../../../../../plugin/src/Fields/Implementations/PreviewTemplates",
            `${name}.ejs`,
          ),
          "utf8",
        ),
      );
      const properties = {
        fileKinds: [kind],
        theme: "light",
        accent: "#009688",
        placeholder: "Drop a file",
        showUploadRequirements: true,
        fileCount: 1,
        maxFileSizeKB: 2048,
      };
      const host = document.createElement("div");
      host.innerHTML = render({ ...properties, sampleFile: file });
      expect(host.textContent).toContain(file!.name);
      expect(host.querySelectorAll("img")).toHaveLength(
        kind === "image" ? 1 : 0,
      );
      expect(host.querySelector("input")).toBeNull();
      host.innerHTML = render(properties);
      expect(host.textContent).not.toContain(file!.name);
      expect(properties).not.toHaveProperty("sampleFile");
    }
  },
);

it.each([
  ["file", ["pdf"], 1, 5120, "Upload one PDF up to 5 MB."],
  [
    "file-dnd",
    ["image", "pdf"],
    2,
    2048,
    "Upload up to 2 images or PDFs, 2 MB each.",
  ],
  ["file", [], 1, 750, "Upload one file up to 750 KB."],
  [
    "file",
    ["text"],
    1,
    1200,
    "Upload one file up to 1,200 KB. Accepted formats are Text.",
  ],
  ["file", ["pdf"], 1, 1536, "Upload one PDF up to 1.5 MB."],
])(
  "previews the %s upload requirements as a sentence",
  (type, fileKinds, fileCount, maxFileSizeKB, expected) => {
    const uploadRequirements = getUploadRequirements(
      {
        type,
        name: "Upload",
        typeClass: "",
        visible: true,
        implements: [],
        properties: [
          {
            type: PropertyType.Checkboxes,
            handle: "fileKinds",
            options: [
              { value: "image", label: "Image" },
              { value: "pdf", label: "PDF" },
              { value: "text", label: "Text" },
            ],
          },
        ],
      },
      { showUploadRequirements: true, fileKinds, fileCount, maxFileSizeKB },
    );
    const render = template(
      readFileSync(
        resolve(
          import.meta.dirname,
          "../../../../../../../../plugin/src/Fields/Implementations/PreviewTemplates",
          type === "file" ? "file-upload.ejs" : "file-drag-n-drop.ejs",
        ),
        "utf8",
      ),
    );

    expect(
      render({
        uploadRequirements,
        accent: "#009688",
        theme: "light",
        placeholder: "Drop a file",
      }),
    ).toContain(expected);
  },
);

it("omits fixtures for unsupported kinds and uses the normal limit when unset", () => {
  expect(selectSampleFile(["audio", "video"])).toBeUndefined();
  expect(selectSampleFile([], 0)).toBeDefined();
});

it("chooses from five image designs and avoids duplicates within a multi-file sample", () => {
  const random = vi.spyOn(Math, "random");
  const appearances = new Set<string>();
  for (let index = 0; index < 5; index++) {
    random.mockReturnValue(index / 5 + 0.01);
    appearances.add(selectSampleFile(["image"])!.data);
  }
  expect(appearances.size).toBe(5);
  random.mockReturnValue(0.999);
  const files = selectSampleFiles(["image"], 2048, 10);
  expect(files).toHaveLength(3);
  expect(new Set(files.map((file) => file.data)).size).toBe(3);
  expect(files.every((file) => file.size <= 2048 * 1000)).toBe(true);
});

it.each([
  [1, 1],
  [2, 2],
  [3, 3],
  [10, 3],
])(
  "limits random samples to %s files with a cap of three",
  (maximum, expected) => {
    const random = vi.spyOn(Math, "random").mockReturnValue(0.999);
    const files = selectSampleFiles(["image"], 2048, maximum);
    expect(files).toHaveLength(expected);
    expect(new Set(files.map((file) => file.name)).size).toBe(expected);
    random.mockReturnValue(0);
    expect(selectSampleFiles(["image"], 2048, maximum)).toHaveLength(1);
  },
);

it("can choose two samples and renders every file in the preview", () => {
  vi.spyOn(Math, "random").mockReturnValue(0.5);
  const files = selectSampleFiles(["image"], 2048, 3);
  expect(files).toHaveLength(2);
  const render = template(
    readFileSync(
      resolve(
        import.meta.dirname,
        "../../../../../../../../plugin/src/Fields/Implementations/PreviewTemplates/file-drag-n-drop.ejs",
      ),
      "utf8",
    ),
  );
  const host = document.createElement("div");
  host.innerHTML = render({
    sampleFile: files[0],
    sampleFiles: files,
    accent: "#009688",
    theme: "light",
    showUploadRequirements: false,
  });
  expect(host.querySelectorAll("img")).toHaveLength(2);
  for (const file of files) expect(host.textContent).toContain(file.name);
});
