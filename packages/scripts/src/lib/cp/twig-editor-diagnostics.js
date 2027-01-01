import { highlightTwigTextarea } from "../../../../client/src/utils/twig-textarea-highlight";
import { whenCpFragmentAdded } from "./fragment-ready";

const containerSelector = "[data-freeform-twig-inspect]";
const boundAttribute = "data-freeform-twig-diagnostic-bound";

function warningCallout(message) {
  const callout = document.createElement("craft-callout");
  callout.setAttribute("variant", "warning");
  callout.setAttribute("appearance", "plain");
  callout.setAttribute("icon", "triangle-exclamation");
  callout.setAttribute("inline", "");
  for (const [index, part] of message.split(/`([^`]+)`/).entries()) {
    if (index % 2 === 0) {
      callout.append(part);
    } else {
      const code = document.createElement("code");
      code.textContent = part;
      callout.append(code);
    }
  }
  return callout;
}

function markMarkdownLines(editor, source, lines) {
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
  if (rows.length !== source.split("\n").length) return;

  // Highlight text inside a fence without rewriting the editor's preview DOM.
  const key = "freeform-markdown-twig-warning";
  const highlight =
    window.Highlight && CSS.highlights && new window.Highlight();
  const markedRows = [];
  for (const line of lines) {
    const row = rows[line - 1];
    if (row instanceof Element) {
      row.setAttribute("data-freeform-twig-warning-line", "");
      markedRows.push(row);
    } else if (row && highlight) {
      const range = document.createRange();
      range.setStart(row.text, row.offset);
      range.setEnd(row.text, row.offset + row.length);
      highlight.add(range);
    }
  }
  if (highlight?.size) CSS.highlights.set(key, highlight);
  return () => {
    for (const row of markedRows) {
      row.removeAttribute("data-freeform-twig-warning-line");
    }
    if (highlight && CSS.highlights.get(key) === highlight)
      CSS.highlights.delete(key);
  };
}

function attachDiagnostic(container, input, field, editorPanel) {
  const wrapper = input?.closest("craft-field");
  if (!wrapper || input.readOnly || input.hasAttribute(boundAttribute)) return;

  const switchId = container.dataset.freeformTwigSwitch;
  const toggle = switchId && document.getElementById(switchId);
  const storage = container.dataset.freeformTwigSkipWhen
    ? container.querySelectorAll('input[name="storage"]')
    : [];
  const skippedStorage = Array.from(storage).find(
    (option) => option.id === container.dataset.freeformTwigSkipWhen,
  );
  const textInput = input.matches("craft-combobox")
    ? input.querySelector('input:not([type="hidden"])')
    : input;
  if (!textInput || textInput.readOnly) return;
  input.setAttribute(boundAttribute, "");
  const warning = document.createElement("div");
  warning.className = "ff-twig-editor-warning";
  warning.slot = "feedback";
  warning.setAttribute("aria-live", "polite");
  wrapper.append(warning);

  const savedSource = textInput.value;
  const matchingSavedErrors = new Set();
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

    const source = textInput.value;
    const advanced = toggle?.getAttribute("aria-checked") === "true";
    if (source !== savedSource || advanced || skippedStorage?.checked) {
      for (const error of matchingSavedErrors) {
        const list = error.parentElement;
        error.remove();
        if (!list?.children.length) list?.remove();
      }
      matchingSavedErrors.clear();
    }
    if (editorPanel?.hidden || skippedStorage?.checked || advanced) return;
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
        const warnings = data.warnings ?? (data.warning ? [data.warning] : []);
        if (
          !warnings.length ||
          controller.signal.aborted ||
          !warning.isConnected
        )
          return;

        const lineLabel = container.dataset.freeformTwigLineLabel;
        const labels = warnings.map(({ line, message }) =>
          line && !(textInput instanceof HTMLInputElement)
            ? (lineLabel || "Line {line}: {message}")
                .replace("{line}", String(line))
                .replace("{message}", () => message)
            : message,
        );
        if (source === savedSource) {
          const savedErrors = wrapper.querySelectorAll(
            ':scope > ul.error-list[slot="feedback"] > li',
          );
          for (const error of savedErrors) {
            const savedMessage = error.textContent.trim().replaceAll("`", "");
            const label = labels.find(
              (label) => savedMessage === label.replaceAll("`", ""),
            );
            if (label) {
              if (!matchingSavedErrors.has(error)) {
                error.classList.add("ff-twig-submit-warning");
                error.replaceChildren(warningCallout(label));
              }
              matchingSavedErrors.add(error);
            }
          }
        }
        if (!matchingSavedErrors.size) {
          warning.append(...Array.from(new Set(labels), warningCallout));
        }
        wrapper.setAttribute("data-freeform-twig-warning", "");

        const editor = wrapper.querySelector(".ace_editor");
        const lines = new Set(
          warnings.map(({ line }) => line).filter((line) => line > 0),
        );
        if (editor && window.ace) {
          const session = window.ace.edit(editor).session;
          const { Range } = window.ace.require("ace/range");
          const markers = Array.from(lines)
            .filter((line) => line <= session.getLength())
            .map((line) =>
              session.addMarker(
                new Range(line - 1, 0, line - 1, 1),
                "ff-twig-editor-warning-line",
                "fullLine",
              ),
            );
          removeMarker = () => {
            for (const marker of markers) session.removeMarker(marker);
          };
        } else if (input.matches("craft-markdown-field")) {
          removeMarker = markMarkdownLines(input, source, lines);
        } else if (input instanceof HTMLTextAreaElement) {
          removeMarker = highlightTwigTextarea(input, lines);
        }
      } catch {
        // Diagnostics are advisory and never interrupt editing.
      }
    }, 450);
  };

  input.addEventListener("input", () => queueMicrotask(refresh));
  for (const option of storage) option.addEventListener("change", refresh);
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
        `input:not([type="hidden"])[name="${name}"], craft-combobox[name="${name}"], textarea[name="${name}"]`,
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
