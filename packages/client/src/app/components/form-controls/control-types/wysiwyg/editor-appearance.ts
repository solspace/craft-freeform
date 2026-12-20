import {
  getCraftColorScheme,
  subscribeToCraftColorScheme,
} from "@ff-client/utils/craft-color-scheme";
import type { Editor } from "tinymce";

export const editorContentStyle = `
  html {
    background: var(--ff-editor-surface);
  }

  body {
    box-sizing: border-box;
    min-height: 100vh;
    margin: 0;
    padding: 12px 16px;
    background: transparent;
    color: var(--ff-editor-text);
  }

  body > :first-child { margin-block-start: 0; }
  body > :last-child { margin-block-end: 0; }
  a { color: var(--ff-editor-link); }

  html[data-theme="dark"] :is(code, pre) {
    color: inherit;
    background: var(--ff-editor-inset) !important;
    border-color: var(--ff-editor-border);
  }
`;

export const setupEditorAppearance = (editor: Editor): void => {
  editor.on("init", () => {
    const root = editor.getDoc().documentElement;
    const sync = () => {
      const scheme = getCraftColorScheme();
      const page = getComputedStyle(document.documentElement);
      root.dataset.theme = scheme;
      root.style.colorScheme = scheme;
      root.style.setProperty(
        "--ff-editor-surface",
        page.getPropertyValue("--c-surface-default"),
      );
      root.style.setProperty(
        "--ff-editor-text",
        page.getPropertyValue("--c-text-default"),
      );
      root.style.setProperty(
        "--ff-editor-link",
        page.getPropertyValue("--c-color-accent-on-quiet"),
      );
      root.style.setProperty(
        "--ff-editor-inset",
        page.getPropertyValue("--c-color-neutral-fill-quiet"),
      );
      root.style.setProperty(
        "--ff-editor-border",
        page.getPropertyValue("--c-color-neutral-border-quiet"),
      );
    };

    sync();
    editor.on("remove", subscribeToCraftColorScheme(sync));
  });
};
