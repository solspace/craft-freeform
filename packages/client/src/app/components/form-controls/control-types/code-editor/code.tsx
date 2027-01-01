import { Control } from "@components/form-controls/control";
import { PreviewSlideout } from "@components/form-controls/preview/preview-slideout";
import { usePreviewRollback } from "@components/form-controls/preview/use-preview-rollback";
import {
  TwigWarningNotice,
  twigDiagnosticContext,
  useTwigWarnings,
} from "@components/form-controls/twig-warning";
import type { ControlType } from "@components/form-controls/types";
import config from "@config/freeform/freeform.config";
import { useAppSelector } from "@editor/store";
import type { CodeEditorProperty } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import type React from "react";

import { CodeEditor } from "./code.editor";
import { CodePreview } from "./code.preview";

const Code: React.FC<ControlType<CodeEditorProperty>> = ({
  value,
  property,
  errors,
  updateValue,
  context,
}) => {
  const { language } = property;
  const editorValue = value?.replaceAll("{#freeform:basic#}", "");
  const legacyHtmlTwig = useAppSelector(
    (state) => state.form?.settings?.general?.allowLegacyHtmlBlockTwig === true,
  );
  const mode = twigDiagnosticContext(property.flags, context);
  const access = config.metadata.freeform.htmlBlockTwigAccess ?? "form";
  const legacy = legacyHtmlTwig && !value?.includes("{#freeform:basic#}");
  const diagnosticContext =
    mode === "isolated"
      ? access === "disabled" || (legacy && access === "craft")
        ? undefined
        : legacy
          ? "isolated"
          : "sandbox"
      : mode;
  const warnings = useTwigWarnings({
    source: value,
    context: diagnosticContext,
    field: property.handle,
  });
  const rollback = usePreviewRollback(
    value,
    updateValue,
    property.handle,
    context,
  );

  return (
    <Control property={property} errors={errors}>
      <PreviewSlideout
        {...rollback}
        title={translate(property.label)}
        preview={<CodePreview value={editorValue} />}
      >
        <CodeEditor
          fullHeight
          value={editorValue}
          language={language}
          updateValue={updateValue}
          warnings={warnings}
        />
        <TwigWarningNotice warnings={warnings} multiline />
      </PreviewSlideout>
    </Control>
  );
};

export default Code;
