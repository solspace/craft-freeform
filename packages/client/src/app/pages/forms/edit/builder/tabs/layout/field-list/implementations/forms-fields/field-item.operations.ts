import type { FieldBase, FieldType } from "@ff-client/types/fields";
import cloneDeep from "lodash/cloneDeep";

export const cloneFieldTypeFromForm = (
  field: FieldBase,
  fieldType: FieldType,
): FieldType => {
  const clone = cloneDeep(fieldType);

  Object.entries(field.properties).forEach(([name, value]) => {
    const property = clone?.properties?.find(
      (property) => property.handle === name,
    );

    if (property && !property.flags?.includes("admin-sensitive")) {
      property.value = value;
    }
  });

  return clone;
};
