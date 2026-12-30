import { Control } from "@components/form-controls/control";
import { PreviewSlideout } from "@components/form-controls/preview/preview-slideout";
import { usePreviewRollback } from "@components/form-controls/preview/use-preview-rollback";
import { TwigReadOnly } from "@components/form-controls/twig-read-only";
import { twigContext } from "@components/form-controls/twig-warnings";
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
  const readOnly = property.flags?.includes("twig-readonly");
  const { checkBasicTwig } = (context ?? {}) as {
    checkBasicTwig?: boolean;
  };
  const link = new URLSearchParams(window.location.search);
  const initialLine =
    link.get("ffFocus") === property.handle
      ? Math.max(1, Number.parseInt(link.get("ffLine"), 10) || 1)
      : undefined;
  const rollback = usePreviewRollback(
    value,
    updateValue,
    property.handle,
    context,
  );

  return (
    <Control property={property} errors={errors} context={context}>
      <PreviewSlideout
        {...rollback}
        title={translate(property.label)}
        preview={<CodePreview value={value} />}
        readOnly={readOnly}
      >
        <CodeEditor
          fullHeight
          value={value}
          language={language}
          readOnly={readOnly}
          diagnosticsContext={
            readOnly
              ? undefined
              : checkBasicTwig
                ? "sandbox"
                : twigContext(property.flags, context)
          }
          showDiagnostics={checkBasicTwig}
          initialLine={initialLine}
          updateValue={updateValue}
        />
      </PreviewSlideout>
      {readOnly && <TwigReadOnly />}
    </Control>
  );
};

export default Code;
