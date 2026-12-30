import type { Editor } from "tinymce";
import { afterEach, describe, expect, it } from "vitest";

import {
  setNotificationTwigHighlights,
  setupNotificationEditorAppearance,
} from "./editor-appearance";
import { getTwigDiagnosticSource } from "./twig-source";

const cleanups: (() => void)[] = [];
afterEach(() => {
  cleanups.splice(0).forEach((cleanup) => {
    cleanup();
  });
  delete document.documentElement.dataset.darkMode;
});

function fixture() {
  const frame = document.createElement("iframe");
  document.body.appendChild(frame);
  const doc = frame.contentDocument!;
  doc.body.innerHTML =
    '<div style="background-color: white"><h1 style="color:#263445">Hello</h1><img src="logo.png" style="width:80px"><p><span style="color:#cf1124;background-color:#fff2cc">Authored color</span></p><span data-freeform-token="form.name">Form Name</span></div>';
  const authored = doc.body.outerHTML;
  const handlers = new Map<string, () => void>();
  const editor = {
    getDoc: () => doc,
    on: (event: string, callback: () => void) => handlers.set(event, callback),
  } as unknown as Editor;
  setupNotificationEditorAppearance(editor);
  cleanups.push(() => {
    handlers.get("remove")?.();
    frame.remove();
  });
  return { doc, authored, handlers };
}

function expectLightCanvas(doc: Document) {
  const computed = doc.defaultView!.getComputedStyle(doc.body);
  expect(computed.backgroundColor).toBe("rgb(255, 255, 255)");
  expect(computed.color).toBe("rgb(38, 52, 69)");
  expect(
    doc.defaultView!.getComputedStyle(doc.documentElement).colorScheme,
  ).toBe("light");
}

describe("notification editing appearance", () => {
  it("isolates and highlights only the flagged code without changing the email HTML", () => {
    const { doc } = fixture();
    const html =
      '<p><code>{{ form.name }}</code> <code dir="ltr">{{ max(1, 2) }}</code></p>';
    doc.body.innerHTML = html;
    const { source, fragments } = getTwigDiagnosticSource(html);
    const lines = source.split("\n");
    expect(fragments).toEqual([
      { kind: "code", index: 0, start: 2, end: 2 },
      { kind: "code", index: 1, start: 4, end: 4 },
    ]);
    expect(lines[3]).toBe('<code dir="ltr">{{ max(1, 2) }}</code>');

    const editor = {
      getBody: () => doc.body,
      getDoc: () => doc,
    } as Editor;
    const removeHighlight = setNotificationTwigHighlights(editor, [
      fragments[1],
    ]);
    const [supported, warned] = doc.body.querySelectorAll("code");
    expect(
      doc.defaultView!.getComputedStyle(supported).backgroundColor,
    ).not.toBe("rgb(255, 233, 190)");
    expect(doc.defaultView!.getComputedStyle(warned).backgroundColor).toBe(
      "rgb(255, 233, 190)",
    );
    expect(doc.body.innerHTML).toBe(html);

    removeHighlight();
    expect(doc.head.querySelector("style")).toBeNull();
    expect(doc.body.innerHTML).toBe(html);
  });

  it("colors the flagged plain-text expressions without adding elements to the email", () => {
    const { doc } = fixture();
    const html = "<p>{{ form.name }} {{ max(1, 2) }} {{ firstName|raw }}</p>";
    doc.body.innerHTML = html;
    const registry = new Map<string, Set<Range>>();
    Object.defineProperties(doc.defaultView, {
      CSS: { value: { highlights: registry } },
      Highlight: {
        value: class extends Set<Range> {
          constructor(...ranges: Range[]) {
            super(ranges);
          }
        },
      },
    });
    const { source, fragments } = getTwigDiagnosticSource(html);
    const lines = source.split("\n");
    const flagged = fragments.filter(
      ({ start }) =>
        lines[start - 1].includes("max(") || lines[start - 1].includes("|raw"),
    );
    const editor = { getBody: () => doc.body, getDoc: () => doc } as Editor;
    const removeHighlight = setNotificationTwigHighlights(editor, flagged);
    const ranges = registry.get("freeform-notification-twig") ?? [];
    expect(Array.from(ranges, (range) => range.toString()).sort()).toEqual([
      "{{ firstName|raw }}",
      "{{ max(1, 2) }}",
    ]);
    expect(doc.body.innerHTML).toBe(html);
    expect(doc.body.querySelector("code")).toBeNull();

    removeHighlight();
    expect(registry.size).toBe(0);
    expect(doc.body.innerHTML).toBe(html);
  });

  it.each(["dark", "light"])(
    "keeps a light email canvas and authored colors in Craft %s mode",
    (mode) => {
      document.documentElement.dataset.darkMode = mode;
      const { doc, authored, handlers } = fixture();
      handlers.get("init")?.();
      expectLightCanvas(doc);
      const color = doc.defaultView!.getComputedStyle(
        doc.body.querySelector("p span")!,
      );
      expect(color.color).toBe("rgb(207, 17, 36)");
      expect(color.backgroundColor).toBe("rgb(255, 242, 204)");
      expect(doc.body.outerHTML).toBe(authored);
      expect(doc.body.querySelector("style")).toBeNull();
    },
  );

  it("keeps the authored email unchanged when Craft appearance changes", () => {
    const { doc, authored, handlers } = fixture();
    handlers.get("init")?.();
    for (const mode of ["dark", "light", "dark"]) {
      document.documentElement.dataset.darkMode = mode;
      document.dispatchEvent(new Event("craft-dark-mode:change"));
      expectLightCanvas(doc);
      expect(doc.body.outerHTML).toBe(authored);
    }
    expect(doc.head.querySelectorAll("style")).toHaveLength(1);
  });

  it("removes its editing stylesheet when the editor closes", () => {
    const { doc, authored, handlers } = fixture();
    handlers.get("init")?.();
    handlers.get("remove")?.();
    expect(doc.head.querySelector("style")).toBeNull();
    expect(doc.body.outerHTML).toBe(authored);
  });
});
