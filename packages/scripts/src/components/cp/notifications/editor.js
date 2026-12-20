import { whenCpReady } from "@lib/cp/ready";

const selector = "[data-freeform-template-editor]";
whenCpReady(() => {
  const editorElement = document.querySelector(selector);
  const id = editorElement?.dataset.input;
  const textarea = id && document.querySelector(`textarea#${CSS.escape(id)}`);
  const field = textarea?.closest("craft-field");
  const control = textarea?.closest("craft-textarea") ?? textarea;
  if (!editorElement || !textarea || !field || !control || !window.ace) return;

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
}, selector);
