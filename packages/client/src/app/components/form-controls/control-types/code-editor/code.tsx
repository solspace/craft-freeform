import { Control } from "@components/form-controls/control";
import { PreviewSlideout } from "@components/form-controls/preview/preview-slideout";
import { usePreviewRollback } from "@components/form-controls/preview/use-preview-rollback";
import {
  TwigWarning,
  twigDiagnosticContext,
} from "@components/form-controls/twig-warning";
import type { ControlType } from "@components/form-controls/types";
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
        />
        {property.flags?.some((flag) =>
          flag.startsWith("twig-diagnostics:"),
        ) && (
          <TwigWarning
            source={value}
            context={twigDiagnosticContext(property.flags, context)}
            field={property.handle}
          />
        )}
      </PreviewSlideout>
    </Control>
  );
};

export default Code;
