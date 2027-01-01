import { editorColorMap } from "@ff-client/utils/color-palette";
import "@components/form-controls/control-types/wysiwyg/tinymce-chrome.css";

import { ControlBlock } from "@components/form-controls/control.block";
import {
  TwigWarningNotice,
  useTwigWarnings,
} from "@components/form-controls/twig-warning";
import config from "@config/freeform/freeform.config";
import { useAppStore } from "@editor/store";
import { useQueryClient } from "@tanstack/react-query";
import { Editor } from "@tinymce/tinymce-react";
import { type FC, useEffect, useState } from "react";
import type { Editor as TinyMce } from "tinymce";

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

import contentStyles from "@ff-shared-styles/tinymce-content.css?inline";

import type { InputControl } from "../../template.modal.types";

import {
  highlightNotificationTwig,
  setupNotificationEditorAppearance,
} from "./editor-appearance";

export const HtmlBodyInput: FC<InputControl> = (props) => {
  const { value, onChange } = props;
  const store = useAppStore();
  const queryClient = useQueryClient();
  const [editor, setEditor] = useState<TinyMce>();
  const warnings = useTwigWarnings({
    source: value,
    context: "form-notification",
    field: "bodyHtml",
  });

  useEffect(() => {
    if (editor) return highlightNotificationTwig(editor, warnings);
  }, [editor, warnings]);

  const {
    templates: { toolbar },
    metadata: {
      tinymce: { stylesPath: _stylesPath, ...localization },
    },
  } = config;

  return (
    <ControlBlock {...props}>
      <div
        className="ff-tinymce-editor"
        data-freeform-twig-warning={warnings.length ? "" : undefined}
      >
        <Editor
          init={{
            ...localization,
            color_map: editorColorMap(),
            branding: false,
            menubar: false,
            statusbar: true,
            promotion: false,
            convert_urls: false,
            content_css: false,
            content_style: contentStyles,
            setup: setupNotificationEditorAppearance,
            store,
            queryClient,
          }}
          value={value}
          onInit={(_, editor) => setEditor(editor)}
          onEditorChange={onChange}
          plugins={plugins}
          toolbar={toolbar}
          licenseKey="gpl"
        />
      </div>
      <TwigWarningNotice warnings={warnings} />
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
