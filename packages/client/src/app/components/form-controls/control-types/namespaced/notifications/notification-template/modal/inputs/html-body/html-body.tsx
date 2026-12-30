import { editorColorMap } from "@ff-client/utils/color-palette";
import "@components/form-controls/control-types/wysiwyg/tinymce-chrome.css";

import { ControlBlock } from "@components/form-controls/control.block";
import {
  TwigWarningMessages,
  useTwigWarnings,
} from "@components/form-controls/twig-warnings";
import config from "@config/freeform/freeform.config";
import { useAppStore } from "@editor/store";
import { useQueryClient } from "@tanstack/react-query";
import { Editor } from "@tinymce/tinymce-react";
import { type FC, useEffect, useMemo, useState } from "react";
import type { Editor as TinyMceEditor } from "tinymce";
import tinymce from "tinymce/tinymce";

import "tinymce/tinymce";
import "tinymce/models/dom/model";
import "tinymce/themes/silver";
import "tinymce/icons/default";
import "tinymce/skins/ui/oxide/skin";
import "tinymce/skins/ui/oxide/content";
import "tinymce/plugins/advlist";
import "tinymce/plugins/autolink";
import "tinymce/plugins/code";
import "tinymce/plugins/codesample";
import "tinymce/plugins/image";
import "tinymce/plugins/link";
import "tinymce/plugins/lists";
import "tinymce/plugins/media";
import "tinymce/plugins/searchreplace";
import "tinymce/plugins/table";

import type { InputControl } from "../../template.modal.types";

import {
  setNotificationTwigHighlights,
  setupNotificationEditorAppearance,
} from "./editor-appearance";
import { registerFormTokens } from "./tokens/tokens.plugin";
import { getTwigDiagnosticSource } from "./twig-source";

registerFormTokens(tinymce);

export const HtmlBodyInput: FC<InputControl> = (props) => {
  const { value, onChange, twigDiagnosticsContext } = props;
  const store = useAppStore();
  const queryClient = useQueryClient();
  const [editor, setEditor] = useState<TinyMceEditor>();
  const { source, fragments } = useMemo(
    () => getTwigDiagnosticSource(value ?? ""),
    [value],
  );
  const warnings = useTwigWarnings(source, twigDiagnosticsContext);

  useEffect(() => {
    if (!editor || !warnings.length) return;

    const flaggedFragments = fragments.filter(({ start, end }) =>
      warnings.some(({ line }) => line >= start && line <= end),
    );

    return setNotificationTwigHighlights(editor, flaggedFragments);
  }, [editor, fragments, warnings]);

  const {
    templates: { toolbar },
    metadata: {
      tinymce: { stylesPath, ...localization },
    },
  } = config;

  return (
    <ControlBlock {...props}>
      <div className="ff-tinymce-editor">
        <Editor
          init={{
            ...localization,
            color_map: editorColorMap(),
            branding: false,
            menubar: false,
            statusbar: true,
            promotion: false,
            convert_urls: false,
            content_css: stylesPath,
            setup: setupNotificationEditorAppearance,
            store,
            queryClient,
          }}
          value={value}
          onInit={(_event, instance) => setEditor(instance)}
          onEditorChange={onChange}
          plugins={plugins}
          toolbar={toolbar}
          licenseKey="gpl"
        />
      </div>
      {twigDiagnosticsContext && <TwigWarningMessages warnings={warnings} />}
    </ControlBlock>
  );
};

const plugins = [
  "autolink",
  "code",
  "codesample",
  "image",
  "link",
  "lists",
  "media",
  "searchreplace",
  "table",
  "freeform-tokens",
];
