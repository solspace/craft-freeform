import type { TwigFinding } from "@components/form-controls/twig-warning";
import type { Editor } from "tinymce";

const twigWarningHighlight = "freeform-notification-twig-warning";

// Keep authored email colors visible while the surrounding editor chrome follows
// Craft's appearance. This stylesheet is never included in the saved email HTML.
export function setupNotificationEditorAppearance(editor: Editor): void {
  let style: HTMLStyleElement | undefined;

  editor.on("init", () => {
    const doc = editor.getDoc();
    if (!doc?.head || style) return;
    style = doc.createElement("style");
    style.dataset.freeformEditorAppearance = "";
    const warningFill = getComputedStyle(
      document.documentElement,
    ).getPropertyValue("--c-color-warning-fill-quiet");
    style.textContent = `
      html { color-scheme: light; background: #fff; }
      body { color: #263445; background: #fff; }
      ::highlight(${twigWarningHighlight}) { background-color: ${warningFill}; }
    `;
    doc.head.appendChild(style);
  });

  editor.on("remove", () => style?.remove());
}

export function highlightNotificationTwig(
  editor: Editor,
  warnings: readonly TwigFinding[],
): (() => void) | undefined {
  const doc = editor.getDoc();
  const view = doc?.defaultView as (Window & typeof globalThis) | null;
  const highlights = view?.CSS?.highlights;
  if (!highlights || !view?.Highlight || !warnings.length) return;

  const names = new Set(
    warnings.flatMap(({ message }) =>
      Array.from(message.matchAll(/`([\w ]+)`/g), ([, name]) => name),
    ),
  );
  if (!names.size) return;
  const namePatterns = Array.from(
    names,
    (name) =>
      new RegExp(`(?:^\\s*${name}\\b|\\|\\s*${name}\\b|\\b${name}\\s*\\()`),
  );

  const highlight = new view.Highlight();
  const walker = doc.createTreeWalker(editor.getBody(), NodeFilter.SHOW_TEXT);
  let block: Element | null = null;
  let text = "";
  let runs: { node: Node; start: number; end: number }[] = [];

  // Highlight DOM ranges across inline formatting without adding markup to the email.
  const markBlock = () => {
    for (const match of text.matchAll(
      /\{\{[\s\S]*?\}\}|\{%[\s\S]*?%\}|\{#[\s\S]*?#\}/g,
    )) {
      if (match[0].startsWith("{#")) continue;
      const twig = match[0]
        .slice(2, -2)
        .replace(/"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'/g, "");
      if (!namePatterns.some((pattern) => pattern.test(twig))) continue;

      const start = match.index;
      const end = start + match[0].length;
      const first = runs.find((run) => start >= run.start && start < run.end);
      const last = runs.find((run) => end > run.start && end <= run.end);
      if (!first || !last) continue;

      const range = doc.createRange();
      range.setStart(first.node, start - first.start);
      range.setEnd(last.node, end - last.start);
      highlight.add(range);
    }
  };

  for (let node = walker.nextNode(); node; node = walker.nextNode()) {
    const parent = node.parentElement;
    if (parent?.closest("[data-freeform-token]")) continue;
    const nextBlock =
      parent?.closest("p,li,td,th,pre,h1,h2,h3,h4,h5,h6,div") ?? null;
    if (block !== nextBlock) {
      markBlock();
      block = nextBlock;
      text = "";
      runs = [];
    }
    const start = text.length;
    text += node.textContent ?? "";
    runs.push({ node, start, end: text.length });
  }
  markBlock();
  highlights.set(twigWarningHighlight, highlight);
  return () => {
    highlights.delete(twigWarningHighlight);
  };
}
