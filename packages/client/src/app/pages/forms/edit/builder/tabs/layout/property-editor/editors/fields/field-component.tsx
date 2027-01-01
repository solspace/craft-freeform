import { FormComponent } from "@components/form-controls";
import ClockFormatControl from "@components/form-controls/control-types/clock-format/clock-format";
import DateOrderControl from "@components/form-controls/control-types/date-order/date-order";
import { ReviewField } from "@components/form-controls/review-field";
import { OptionSampleArea } from "@editor/builder/sample-data/sample-data.styles";
import { SampleDataDefault } from "@editor/builder/sample-data/sample-data-default";
import { SampleDataOptions } from "@editor/builder/sample-data/sample-data-options";
import { RedirectSecurityField } from "@editor/builder/tabs/form-settings/redirect-security-field";
import { useAppDispatch, useAppSelector } from "@editor/store";
import { useValueUpdateGenerator } from "@editor/store/hooks/value-update-generator";
import { type Field, fieldActions } from "@editor/store/slices/layout/fields";
import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import { type FieldType, Implementation } from "@ff-client/types/fields";
import { type Property, PropertyType } from "@ff-client/types/properties";
import type React from "react";

import {
  LocationIntegration,
  LocationRequiredComponents,
} from "./location-integration";

import { RatingDefaultValue } from "./rating-default-value";

type Props = {
  control?: React.ComponentProps<typeof FormComponent>["control"];
  property: Property;
  field: Field;
  type: FieldType;
  autoFocus?: boolean;
};

export const FieldComponent: React.FC<Props> = ({
  property,
  control,
  field,
  type,
  autoFocus,
}) => {
  const dispatch = useAppDispatch();
  const allowAdvancedFieldTwig = useAppSelector(
    (state) =>
      state.form?.settings?.general?.allowLegacyFieldAttributeTwig === true,
  );
  const { getTranslation, updateTranslation, canUseTranslationValue } =
    useTranslations(field);

  const context = {
    id: field.id,
    ...field.properties,
  };

  const generateUpdateHandler = useValueUpdateGenerator(
    type.properties,
    context,
    (handle, value) => {
      if (!updateTranslation(handle, value)) {
        dispatch(
          fieldActions.edit({
            uid: field.uid,
            handle,
            value,
          }),
        );
      }
    },
  );

  const value = field.properties?.[property.handle];
  const translationEnabledValue = getTranslation(property.handle, value);
  const reviewParams = new URLSearchParams(window.location.search);
  const focusReview =
    reviewParams.get("ffField") === field.uid &&
    reviewParams.get("ffFocus") === property.handle;
  const checkPlaceholderTwig =
    property.handle === "placeholder" &&
    property.type === PropertyType.String &&
    !allowAdvancedFieldTwig;

  if (property.flags?.includes("admin-sensitive")) {
    return (
      <ReviewField active={focusReview}>
        <RedirectSecurityField
          property={property}
          value={value}
          updateValue={generateUpdateHandler(property)}
          errors={field.errors?.[property.handle]}
        />
      </ReviewField>
    );
  }

  if (property.handle === "sampleData" && !control) return null;

  if (
    !control &&
    property.handle === "defaultValue" &&
    !type?.implements.includes(Implementation.Options) &&
    (property.type === PropertyType.String ||
      property.type === PropertyType.Textarea)
  ) {
    return (
      <SampleDataDefault
        property={property}
        value={
          canUseTranslationValue(property) ? translationEnabledValue : value
        }
        updateValue={generateUpdateHandler(property)}
        context={field}
        errors={field.errors?.[property.handle]}
        fieldType={type?.type ?? "text"}
      />
    );
  }

  const component = (
    <FormComponent
      control={
        control ||
        (type?.type === "rating" && property.handle === "defaultValue"
          ? RatingDefaultValue
          : type?.type === "datetime" && property.handle === "clock24h"
            ? ClockFormatControl
            : type?.type === "datetime" && property.handle === "dateOrder"
              ? DateOrderControl
              : type?.type === "location" && property.handle === "integration"
                ? LocationIntegration
                : type?.type === "location" &&
                    property.handle === "requiredComponents"
                  ? LocationRequiredComponents
                  : undefined)
      }
      autoFocus={autoFocus && !focusReview}
      value={canUseTranslationValue(property) ? translationEnabledValue : value}
      property={
        checkPlaceholderTwig
          ? {
              ...property,
              flags: [...(property.flags ?? []), "twig-diagnostics:sandbox"],
            }
          : property
      }
      updateValue={generateUpdateHandler(property)}
      errors={field.errors?.[property.handle]}
      context={field}
    />
  );
  const sampleProperty = type?.properties.find(
    (item) => item.handle === "sampleData",
  );
  const showSampleAction =
    (type?.type === "rating" && property.handle === "maxValue") ||
    (["file", "file-dnd"].includes(type?.type) &&
      property.handle === "fileKinds");
  if (sampleProperty && showSampleAction) {
    return (
      <OptionSampleArea>
        {component}
        <span className="sample-data-action">
          <SampleDataOptions
            property={sampleProperty}
            value={field.properties.sampleData}
            updateValue={generateUpdateHandler(sampleProperty)}
          />
        </span>
      </OptionSampleArea>
    );
  }
  return <ReviewField active={focusReview}>{component}</ReviewField>;
};
