import { whenCpReady } from "@lib/cp/ready";
import "@lib/cp/twig-editor-diagnostics";

const selector = "[data-freeform-template-editor]";
const scanEditor = "[data-freeform-twig-scan-editor]";

function focusScanField(container, editor, editorInput) {
  const params = new URLSearchParams(window.location.search);
  const target = document.getElementById(params.get("ffFocus") ?? "");
  if (!target || !container?.contains(target)) return;

  const requested = Number(params.get("ffLine"));
  const line = Number.isSafeInteger(requested) && requested > 0 ? requested : 1;
  if (editor && target === editorInput) {
    const editorElement = container.querySelector(selector);
    editorElement?.scrollIntoView({ block: "center" });
    editor.gotoLine(line, 0);
    editor.focus();
  } else if (target.getClientRects().length) {
    target.scrollIntoView({ block: "center" });
    const input =
      target.querySelector("textarea") ??
      target.shadowRoot?.querySelector("textarea") ??
      target;
    input.focus({ preventScroll: true });
    if (input instanceof HTMLTextAreaElement) {
      const lines = input.value.split("\n");
      const offset = lines
        .slice(0, Math.min(line - 1, lines.length - 1))
        .reduce((length, value) => length + value.length + 1, 0);
      input.setSelectionRange(offset, offset);
    }
  }
}

whenCpReady(() => {
  const container = document.querySelector(scanEditor);
  const editorElement = document.querySelector(selector);
  const id = editorElement?.dataset.input;
  const textarea = id && document.querySelector(`textarea#${CSS.escape(id)}`);
  const field = textarea?.closest("craft-field");
  const control = textarea?.closest("craft-textarea") ?? textarea;
  if (!editorElement || !textarea || !field || !control || !window.ace) {
    requestAnimationFrame(() => focusScanField(container));
    return;
  }

  editorElement.slot = "input";
  field.append(editorElement);
  editorElement.hidden = false;

  const editor = window.ace.edit(editorElement);
  editor.setTheme(`ace/theme/${editorElement.dataset.aceTheme}`);
  const blockPadding = Number(editorElement.dataset.aceBlockPadding);
  if (blockPadding > 0) {
    editor.renderer.setScrollMargin(blockPadding, blockPadding);
  }
  editor.session.setUseWorker(false);
  editor.session.setMode(`ace/mode/${editorElement.dataset.aceMode}`);
  if (editorElement.hasAttribute("data-ace-wrap")) {
    editor.session.setUseWrapMode(true);
  }
  editor.session.setValue(textarea.value);
  editor.session.on("change", () => {
    const value = editor.session.getValue();
    if (value === textarea.value) return;
    textarea.value = value;
    textarea.dispatchEvent(new Event("input", { bubbles: true }));
  });
  editor.textInput
    .getElement()
    .setAttribute("aria-label", editorElement.dataset.label);
  control.hidden = true;
  editor.resize();
  requestAnimationFrame(() => focusScanField(container, editor, textarea));
}, `${selector}, ${scanEditor}`);
