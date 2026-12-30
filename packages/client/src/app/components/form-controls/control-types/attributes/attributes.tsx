import { useRenderContext } from "@components/form-controls/context/render.context";
import { Control } from "@components/form-controls/control";
import { FormErrorList } from "@components/form-controls/error-list";
import { PreviewableComponent } from "@components/form-controls/preview/previewable-component";
import { TwigReadOnly } from "@components/form-controls/twig-read-only";
import type { ControlType } from "@components/form-controls/types";
import { useDebounce } from "@ff-client/hooks/use-debounce";
import type { AttributeProperty } from "@ff-client/types/properties";
import isEqual from "lodash/isEqual";
import type React from "react";
import { useEffect, useState } from "react";

import { AttributesEditor } from "./attributes.editor";
import { cleanAttributes } from "./attributes.operations";
import { AttributePreview } from "./attributes.preview";
import type {
  AttributeCollection,
  AttributeTwigEditing,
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
  const twigEditing = (
    context as { attributeTwigEditing?: AttributeTwigEditing }
  )?.attributeTwigEditing;
  const [editableAttributes, setEditableAttributes] = useState(
    convertToEditable(attributes),
  );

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
    <div>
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
          updateValue={setEditableAttributes}
          errors={errors}
          twigEditing={twigEditing}
        />
      </PreviewableComponent>
      {Object.keys(twigEditing?.locked ?? {}).length > 0 && (
        <TwigReadOnly message="Attributes with advanced Twig are read only. Ask an admin to make changes." />
      )}
    </div>
  );

  if (size === "small") {
    return (
      <>
        {preview}
        <FormErrorList errors={errors} role="alert" />
      </>
    );
  }

  return (
    <Control property={property} errors={errors}>
      {preview}
    </Control>
  );
};

export default Attributes;
