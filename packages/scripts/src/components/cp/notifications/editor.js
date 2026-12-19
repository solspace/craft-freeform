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
  editor.session.setUseWorker(false);
  editor.session.setMode(`ace/mode/${editorElement.dataset.aceMode}`);
  editor.session.setValue(textarea.value);
  editor.session.on("change", () => {
    textarea.value = editor.session.getValue();
  });
  editor.textInput
    .getElement()
    .setAttribute("aria-label", editorElement.dataset.label);
  control.hidden = true;
  editor.resize();
}, selector);
