import { describe, expect, it } from "vitest";
import {
  attributesToString,
  attributeTwigChanges,
  cleanAttributes,
} from "./attributes.operations";

describe("attributes -> operations", () => {
  describe("attributeTwigChanges()", () => {
    it("ignores plain edits and unchanged Twig", () => {
      expect(
        attributeTwigChanges(
          [
            ["class", "new"],
            ["title", "{{ form.name }}"],
          ],
          { class: "old", title: "{{ form.name }}" },
        ),
      ).toEqual({
        changed: false,
        cells: [
          { name: false, value: false },
          { name: false, value: false },
        ],
      });
    });

    it("identifies edited Twig in either cell and detects removed Twig", () => {
      const saved = { title: "{{ form.name }}" };
      expect(
        attributeTwigChanges(
          [
            ["{{ form.handle }}", ""],
            ["title", "Text"],
          ],
          saved,
        ),
      ).toEqual({
        changed: true,
        cells: [
          { name: true, value: false },
          { name: false, value: true },
        ],
      });
      expect(attributeTwigChanges([], saved).changed).toBe(true);
    });
  });

  describe("attributesToString()", () => {
    it("converts filled string attributes", () => {
      expect(
        attributesToString([
          ["data-test", "one"],
          ["some-attr", "value"],
        ]),
      ).toBe('data-test="one" some-attr="value"');
    });

    it("converts truthy boolean values or empty values to empty data attributes", () => {
      expect(
        attributesToString([
          ["some-attr", ""],
          ["with-null", null],
        ]),
      ).toBe("some-attr with-null");
    });

    it("skips empty key, value pairs", () => {
      expect(
        attributesToString([
          [null, null],
          ["", ""],
          ["", null],
          [null, ""],
        ]),
      ).toBe("");
    });
  });

  describe("cleanAttributes()", () => {
    it("clears all values with null", () => {
      expect(
        cleanAttributes({
          container: [
            [null, null],
            ["one", "two"],
            [null, null],
            [null, null],
            [null, "two"],
            ["one", null],
          ],
        }),
      ).toEqual({
        container: [
          ["one", "two"],
          [null, "two"],
          ["one", null],
        ],
      });
    });

    it("clears all values with empty string", () => {
      expect(
        cleanAttributes({
          container: [
            ["", ""],
            ["one", "two"],
          ],
        }),
      ).toEqual({
        container: [["one", "two"]],
      });
    });
  });
});
