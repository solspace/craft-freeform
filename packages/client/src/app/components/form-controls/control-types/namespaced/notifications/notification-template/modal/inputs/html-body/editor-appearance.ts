import type { Editor } from "tinymce";

import { getTwigTextMatches, type TwigFragment } from "./twig-source";

const highlightName = "freeform-notification-twig";

// Keep authored email colors visible while the surrounding editor chrome follows
// Craft's appearance. This stylesheet is never included in the saved email HTML.
export function setupNotificationEditorAppearance(editor: Editor): void {
  let style: HTMLStyleElement | undefined;

  editor.on("init", () => {
    const doc = editor.getDoc();
    if (!doc?.head || style) return;
    style = doc.createElement("style");
    style.dataset.freeformEditorAppearance = "";
    style.textContent = `
      html { color-scheme: light; background: #fff; }
      body { color: #263445; background: #fff; }
    `;
    doc.head.appendChild(style);
  });

  editor.on("remove", () => style?.remove());
}

export function setNotificationTwigHighlights(
  editor: Editor,
  fragments: TwigFragment[],
): () => void {
  const body = editor.getBody();
  const doc = editor.getDoc();
  if (!body || !doc?.head || !fragments.length) return () => {};

  const code = body.querySelectorAll("code");
  const selectors: string[] = [];
  for (const { kind, index } of fragments) {
    if (kind !== "code") continue;
    let node: Element | null = code[index];
    if (!node) continue;
    const path: string[] = [];
    while (node?.parentElement && node !== body) {
      const position = Array.from(node.parentElement.children).indexOf(node);
      path.unshift(`:nth-child(${position + 1})`);
      node = node.parentElement;
    }
    selectors.push(`body > ${path.join(" > ")}`);
  }

  const frame = doc.defaultView as (Window & typeof globalThis) | null;
  const registry = frame?.CSS?.highlights;
  const highlightedText = fragments.filter(({ kind }) => kind === "text");
  if (registry && frame?.Highlight && highlightedText.length) {
    const matches = getTwigTextMatches(body);
    const ranges = highlightedText.flatMap(({ index }) => {
      const match = matches[index];
      if (!match) return [];

      const range = doc.createRange();
      range.setStart(match.node, match.start);
      range.setEnd(match.node, match.end);
      return [range];
    });
    if (ranges.length) {
      registry.set(highlightName, new frame.Highlight(...ranges));
    }
  }

  const style = doc.createElement("style");
  style.textContent = `
    ::highlight(${highlightName}) {
      background-color: #ffe9be;
      color: #864409;
    }
    ${
      selectors.length
        ? `
    ${selectors.join(",\n")} {
      background-color: #ffe9be;
      border-color: #d5a357;
      color: #864409;
    }`
        : ""
    }
  `;
  doc.head.appendChild(style);

  return () => {
    registry?.delete(highlightName);
    style.remove();
  };
}
