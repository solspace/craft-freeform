import { whenCpFragmentAdded } from "./fragment-ready";

const containerSelector = "[data-freeform-twig-inspect]";
const bound = new WeakSet();

function markMarkdownLine(editor, source, line) {
  const preview = editor.querySelector(".overtype-preview");
  if (!preview) return;

  // OverType groups list items and fenced code in the rendered preview.
  const rows = [];
  for (const block of preview.children) {
    if (block.matches("ol, ul")) {
      rows.push(...block.children);
    } else if (block.matches("pre.code-block")) {
      const code = block.querySelector("code");
      const text = code?.firstChild;
      if (text?.nodeType !== Node.TEXT_NODE || text !== code.lastChild) return;
      let offset = 0;
      for (const content of text.textContent.split("\n")) {
        rows.push({ text, offset, length: content.length });
        offset += content.length + 1;
      }
    } else {
      rows.push(block);
    }
  }
  const row = rows[line - 1];
  if (rows.length !== source.split("\n").length || !row) return;
  if (row instanceof Element) {
    row.setAttribute("data-freeform-twig-warning-line", "");
    return () => row.removeAttribute("data-freeform-twig-warning-line");
  }

  // Highlight text inside a fence without rewriting the editor's preview DOM.
  if (!window.Highlight || !CSS.highlights) return;
  const range = document.createRange();
  range.setStart(row.text, row.offset);
  range.setEnd(row.text, row.offset + row.length);
  const key = "freeform-markdown-twig-warning";
  const highlight = new window.Highlight(range);
  CSS.highlights.set(key, highlight);
  return () => {
    if (CSS.highlights.get(key) === highlight) CSS.highlights.delete(key);
  };
}

function attachDiagnostic(container, input, field, editorPanel) {
  const wrapper = input?.closest("craft-field");
  if (!wrapper || input.readOnly || bound.has(input)) return;
  bound.add(input);

  const switchId = container.dataset.freeformTwigSwitch;
  const toggle = switchId && document.getElementById(switchId);
  const warning = document.createElement("div");
  warning.className = "ff-twig-editor-warning";
  warning.slot = "feedback";
  warning.setAttribute("aria-live", "polite");
  wrapper.append(warning);

  let timer;
  let request;
  let removeMarker;
  const refresh = () => {
    clearTimeout(timer);
    request?.abort();
    warning.replaceChildren();
    wrapper.removeAttribute("data-freeform-twig-warning");
    removeMarker?.();
    removeMarker = undefined;

    if (editorPanel?.hidden || toggle?.getAttribute("aria-checked") === "true")
      return;
    const source = input.value;
    const context = container.dataset.freeformTwigContext;
    if (
      !/\{[{%#]/.test(source) &&
      !(context === "export" && /^\s*\$\w+\s*$/.test(source))
    )
      return;
    const csrf =
      window.Craft?.csrfTokenValue ??
      input.closest("form")?.querySelector('input[name="_token"]')?.value;
    if (!csrf) return;

    const controller = new AbortController();
    request = controller;
    timer = window.setTimeout(async () => {
      if (!input.isConnected) return;
      try {
        const response = await fetch(container.dataset.freeformTwigInspect, {
          method: "POST",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-CSRF-Token": csrf,
          },
          body: JSON.stringify({ source, context, field }),
          signal: controller.signal,
        });
        if (!response.ok) return;
        const data = await response.json();
        if (!data.warning || controller.signal.aborted || !warning.isConnected)
          return;

        const { line, message } = data.warning;
        const callout = document.createElement("craft-callout");
        callout.setAttribute("variant", "warning");
        callout.setAttribute("appearance", "plain");
        callout.setAttribute("icon", "triangle-exclamation");
        callout.setAttribute("inline", "");
        const lineLabel = container.dataset.freeformTwigLineLabel;
        callout.textContent =
          line && lineLabel && !(input instanceof HTMLInputElement)
            ? lineLabel
                .replace("{line}", String(line))
                .replace("{message}", () => message)
            : message;
        warning.append(callout);
        wrapper.setAttribute("data-freeform-twig-warning", "");

        const editor = wrapper.querySelector(".ace_editor");
        if (editor && line > 0 && window.ace) {
          const session = window.ace.edit(editor).session;
          const { Range } = window.ace.require("ace/range");
          const row = Math.min(line, session.getLength()) - 1;
          const marker = session.addMarker(
            new Range(row, 0, row, 1),
            "ff-twig-editor-warning-line",
            "fullLine",
          );
          removeMarker = () => session.removeMarker(marker);
        } else if (input.matches("craft-markdown-field") && line > 0) {
          removeMarker = markMarkdownLine(input, source, line);
        }
      } catch {
        // Diagnostics are advisory and never interrupt editing.
      }
    }, 450);
  };

  input.addEventListener("input", refresh);
  if (toggle) {
    new MutationObserver(refresh).observe(toggle, {
      attributeFilter: ["aria-checked"],
    });
  }
  if (editorPanel) {
    new MutationObserver(refresh).observe(editorPanel, {
      attributeFilter: ["hidden"],
    });
  }
  refresh();
}

whenCpFragmentAdded(containerSelector, () => {
  for (const container of document.querySelectorAll(containerSelector)) {
    const fields = container.dataset.freeformTwigFields?.split(" ") ?? [];
    for (const field of fields) {
      const name = CSS.escape(field);
      const input = container.querySelector(
        `input:not([type="hidden"])[name="${name}"], textarea[name="${name}"]`,
      );
      const panels = container.querySelectorAll(`[data-twig-source="${name}"]`);
      attachDiagnostic(container, input, field);
      for (const panel of panels) {
        attachDiagnostic(
          container,
          panel.querySelector("craft-markdown-field, textarea"),
          field,
          panel,
        );
      }
    }
  }
});
