import {
  PreviewContainer,
  PreviewEditor,
} from "@components/form-controls/preview/previewable-component.styles";
import {
  getCraftColorScheme,
  subscribeToCraftColorScheme,
} from "@ff-client/utils/craft-color-scheme";
import { Editor, type OnMount } from "@monaco-editor/react";
import type React from "react";
import { useEffect, useState, useSyncExternalStore } from "react";

type Props = {
  value: string;
  language: string;
  updateValue: (value: string) => void;
  fullHeight?: boolean;
  warnings?: readonly TwigFinding[];
};

export const CodeEditor: React.FC<Props> = ({
  value,
  language,
  updateValue,
  fullHeight = false,
  warnings,
}) => {
  const scheme = useSyncExternalStore(
    subscribeToCraftColorScheme,
    getCraftColorScheme,
  );
  const [codeEditor, setCodeEditor] = useState<Parameters<OnMount>[0]>();

  useEffect(() => {
    if (!codeEditor || !warnings?.length) return;
    const lineCount = codeEditor.getModel()?.getLineCount() ?? 0;
    const decorations = codeEditor.createDecorationsCollection(
      Array.from(twigWarningLines(warnings))
        .filter((line) => line <= lineCount)
        .map((line) => ({
          range: {
            startLineNumber: line,
            endLineNumber: line,
            startColumn: 1,
            endColumn: 1,
          },
          options: {
            isWholeLine: true,
            className: "ff-client-twig-warning-line",
          },
        })),
    );
    return () => decorations.clear();
  }, [codeEditor, warnings]);

  return (
    <PreviewEditor>
      <PreviewContainer>
        <Editor
          height={fullHeight ? "100%" : 500}
          value={value}
          defaultLanguage={language}
          theme={scheme === "dark" ? "vs-dark" : "vs"}
          onChange={updateValue}
          onMount={(editor) => {
            setCodeEditor(editor);
            document.body.classList.remove("underline-links");
          }}
          options={{
            padding: { top: 12, bottom: 12 },
            lineDecorationsWidth: 12,
            scrollbar: {
              verticalScrollbarSize: 5,
              horizontalScrollbarSize: 5,
            },
          }}
        />
      </PreviewContainer>
    </PreviewEditor>
  );
};

import {
  type TwigFinding,
  twigWarningLines,
} from "@components/form-controls/twig-warning";
