import {
  PreviewContainer,
  PreviewEditor,
} from "@components/form-controls/preview/previewable-component.styles";
import {
  getCraftColorScheme,
  subscribeToCraftColorScheme,
} from "@ff-client/utils/craft-color-scheme";
import { Editor } from "@monaco-editor/react";
import type React from "react";
import { useSyncExternalStore } from "react";

type Props = {
  value: string;
  language: string;
  updateValue: (value: string) => void;
  fullHeight?: boolean;
};

export const CodeEditor: React.FC<Props> = ({
  value,
  language,
  updateValue,
  fullHeight = false,
}) => {
  const scheme = useSyncExternalStore(
    subscribeToCraftColorScheme,
    getCraftColorScheme,
  );

  return (
    <PreviewEditor>
      <PreviewContainer>
        <Editor
          height={fullHeight ? "100%" : 500}
          value={value}
          defaultLanguage={language}
          theme={scheme === "dark" ? "vs-dark" : "vs"}
          onChange={updateValue}
          onMount={() => {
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
