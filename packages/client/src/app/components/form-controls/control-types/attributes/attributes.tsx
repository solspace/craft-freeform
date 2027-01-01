import { useRenderContext } from "@components/form-controls/context/render.context";
import { Control } from "@components/form-controls/control";
import { FormErrorList } from "@components/form-controls/error-list";
import { PreviewableComponent } from "@components/form-controls/preview/previewable-component";
import { TwigWarning } from "@components/form-controls/twig-warning";
import type { ControlType } from "@components/form-controls/types";
import { useAppSelector } from "@editor/store";
import { useDebounce } from "@ff-client/hooks/use-debounce";
import type { AttributeProperty } from "@ff-client/types/properties";
import isEqual from "lodash/isEqual";
import type React from "react";
import { useEffect, useState } from "react";

import { AttributesEditor } from "./attributes.editor";
import { cleanAttributes } from "./attributes.operations";
import { AttributePreview } from "./attributes.preview";
import { AttributesWithFeedback } from "./attributes.preview.styles";
import type {
  AttributeCollection,
  EditableAttributeCollection,
} from "./attributes.types";

const convertToEditable = (
  value: AttributeCollection,
): EditableAttributeCollection => {
  const converted: EditableAttributeCollection = {};
  for (const key in value) {
    converted[key] = Object.entries(value[key]);
  }

  return converted;
};

const convertFromEditable = (
  value: EditableAttributeCollection,
): AttributeCollection => {
  const converted: AttributeCollection = {};
  for (const key in value) {
    converted[key] = {};
    for (const [attrKey, attrValue] of value[key]) {
      converted[key][attrKey] = attrValue;
    }
  }
  return converted;
};

const Attributes: React.FC<ControlType<AttributeProperty>> = ({
  value: attributes,
  property,
  errors,
  updateValue,
  context,
}) => {
  const { size } = useRenderContext();
  const allowLegacyTwig = useAppSelector(
    (state) =>
      state.form?.settings?.general?.allowLegacyFieldAttributeTwig === true,
  );
  const [editableAttributes, setEditableAttributes] = useState(
    convertToEditable(attributes),
  );
  const [dismissedErrors, setDismissedErrors] = useState<string[]>();
  const visibleErrors = errors === dismissedErrors ? undefined : errors;
  const checkFieldTwig =
    !allowLegacyTwig && !!(context as { uid?: string } | undefined)?.uid;
  const twigSources: Iterable<string> =
    checkFieldTwig && !visibleErrors?.length
      ? new Set(
          Object.values(editableAttributes)
            .flat(2)
            .filter((source) => /\{[{%#]/.test(source)),
        )
      : [];

  const debouncedValue = useDebounce(editableAttributes, 1000);

  // When local edits settle, sync back to redux only if the converted value changed
  useEffect(() => {
    const next = convertFromEditable(debouncedValue);
    if (!isEqual(next, attributes)) {
      updateValue(next);
    }
  }, [debouncedValue, updateValue, attributes]);

  // Only update local editable state if incoming props actually changed
  useEffect(() => {
    const incoming = convertToEditable(attributes);
    setEditableAttributes((current) =>
      isEqual(incoming, current) ? current : incoming,
    );
  }, [attributes]);

  const preview = (
    <AttributesWithFeedback>
      <PreviewableComponent
        preview={
          <AttributePreview
            property={property}
            attributes={editableAttributes}
          />
        }
        onAfterEdit={() => {
          const cleaned = convertFromEditable(
            cleanAttributes(editableAttributes),
          );

          if (!isEqual(cleaned, attributes)) {
            updateValue(cleaned);
          }
        }}
      >
        <AttributesEditor
          property={property}
          attributes={editableAttributes}
          updateValue={(value) => {
            if (errors?.length) setDismissedErrors(errors);
            setEditableAttributes(value);
          }}
          checkFieldTwig={checkFieldTwig && !visibleErrors?.length}
        />
      </PreviewableComponent>
      {Array.from(twigSources, (source) => (
        <TwigWarning
          key={source}
          source={source}
          context="sandbox"
          field="attributes"
        />
      ))}
      <FormErrorList errors={visibleErrors} />
    </AttributesWithFeedback>
  );

  if (size === "small") {
    return preview;
  }

  return <Control property={property}>{preview}</Control>;
};

export default Attributes;
