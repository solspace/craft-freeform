import {
  PreviewContainer,
  PreviewEditor,
} from "@components/form-controls/preview/previewable-component.styles";
import { TwigReadOnly } from "@components/form-controls/twig-read-only";
import {
  TwigWarningMessages,
  useTwigWarnings,
} from "@components/form-controls/twig-warnings";
import { Editor, type OnMount } from "@monaco-editor/react";
import type React from "react";
import { useEffect, useState } from "react";

type Props = {
  value: string;
  language: string;
  updateValue: (value: string) => void;
  fullHeight?: boolean;
  diagnosticsContext?: string;
  showDiagnostics?: boolean;
  initialLine?: number;
  readOnly?: boolean;
};

export const CodeEditor: React.FC<Props> = ({
  value,
  language,
  updateValue,
  fullHeight = false,
  diagnosticsContext,
  showDiagnostics,
  initialLine,
  readOnly = false,
}) => {
  const [editorSession, setEditorSession] = useState<Parameters<OnMount>>();
  const warnings = useTwigWarnings(value, diagnosticsContext);

  useEffect(() => {
    if (!editorSession || !diagnosticsContext) return;

    const [editor, monaco] = editorSession;
    const model = editor.getModel();
    if (!model || model.isDisposed()) return;

    const markers = warnings
      .filter(({ line }) => line >= 1 && line <= model.getLineCount())
      .map(({ line, message }) => ({
        startLineNumber: line,
        endLineNumber: line,
        startColumn: model.getLineFirstNonWhitespaceColumn(line) || 1,
        endColumn: model.getLineMaxColumn(line),
        message,
        severity: monaco.MarkerSeverity.Warning,
      }));
    monaco.editor.setModelMarkers(model, "freeform-twig", markers);
    const highlightedLines = editor.createDecorationsCollection(
      markers.map((marker) => ({
        range: marker,
        options: { isWholeLine: true, className: "ff-twig-warning-line" },
      })),
    );

    return () => {
      if (!model.isDisposed()) {
        highlightedLines.clear();
        monaco.editor.setModelMarkers(model, "freeform-twig", []);
      }
    };
  }, [diagnosticsContext, editorSession, warnings]);

  return (
    <PreviewEditor>
      {showDiagnostics && warnings.length > 0 && (
        <TwigWarningMessages warnings={warnings} />
      )}
      <PreviewContainer>
        <Editor
          height={fullHeight ? "100%" : 500}
          value={value}
          defaultLanguage={language}
          onChange={updateValue}
          onMount={(editor, monaco) => {
            document.body.classList.remove("underline-links");
            setEditorSession([editor, monaco]);
            if (initialLine) {
              const lineNumber = Math.min(
                initialLine,
                editor.getModel()?.getLineCount() ?? 1,
              );
              editor.setPosition({ lineNumber, column: 1 });
              editor.revealLineInCenter(lineNumber);
              editor.focus();
            }
          }}
          options={{
            readOnly,
            domReadOnly: readOnly,
            hover: diagnosticsContext ? { above: false } : undefined,
            scrollbar: {
              verticalScrollbarSize: 5,
              horizontalScrollbarSize: 5,
            },
          }}
        />
      </PreviewContainer>
      {readOnly && <TwigReadOnly />}
    </PreviewEditor>
  );
};
