import type { ExtendedFormType } from "@ff-client/types/forms";
import { expect, it } from "vitest";
import {
  htmlTwigChangedLine,
  placeholderTwigChanged,
} from "./field-twig-warning";

const form = (placeholder: string, enabled = true) =>
  ({
    settings: { general: { allowLegacyFieldAttributeTwig: enabled } },
    layout: { fields: [{ uid: "field-id", properties: { placeholder } }] },
    translations: { 2: { fields: { "field-id": { placeholder: "Nom" } } } },
  }) as ExtendedFormType;

it.each([
  ["Name", "Full name", false],
  ["Name", "{{ form.name }}", true],
  ["{{ form.name }}", "{{ form.name }}", false],
  ["{{ form.name }}", "{{ form.handle }}", true],
  ["{{ form.name }}", "", true],
  ["{{\r\n form.name }}", "{{\n form.name }}", false],
])(
  "compares the saved and edited Twig sources in a placeholder",
  (before, after, changed) => {
    expect(placeholderTwigChanged(form(before), "field-id", after)).toBe(
      changed,
    );
  },
);

it("checks the saved translation and falls back to the base for untranslated sites", () => {
  const savedForm = form("{{ form.name }}");
  expect(placeholderTwigChanged(savedForm, "field-id", "Prénom", 2)).toBe(
    false,
  );
  expect(placeholderTwigChanged(savedForm, "field-id", "Prénom", 3)).toBe(true);
});

it("warns for Twig on a new field only when its saved form enables the scope", () => {
  expect(
    placeholderTwigChanged(form("Name"), "new-field", "{{ form.name }}"),
  ).toBe(true);
  expect(
    placeholderTwigChanged(form("Name", false), "new-field", "{{ form.name }}"),
  ).toBe(false);
});

it("flags the changed HTML line under the saved advanced scope and clears on revert", () => {
  const saved = form("");
  saved.settings.general.allowLegacyHtmlBlockTwig = true;
  const original = "<p>Welcome</p>\n\n{{ form.name }}";
  saved.layout.fields[0].properties = { twig: true, content: original };

  expect(
    htmlTwigChangedLine(saved, "field-id", original, true),
  ).toBeUndefined();
  expect(
    htmlTwigChangedLine(
      saved,
      "field-id",
      "<p>Welcome</p>\n\n{{ form.handle }}",
      true,
    ),
  ).toBe(3);
  expect(htmlTwigChangedLine(saved, "field-id", original, false)).toBe(3);
});
