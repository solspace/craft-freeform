import { FormComponent } from "@components/form-controls";
import ClockFormatControl from "@components/form-controls/control-types/clock-format/clock-format";
import DateOrderControl from "@components/form-controls/control-types/date-order/date-order";
import config from "@config/freeform/freeform.config";
import { OptionSampleArea } from "@editor/builder/sample-data/sample-data.styles";
import { SampleDataDefault } from "@editor/builder/sample-data/sample-data-default";
import { SampleDataOptions } from "@editor/builder/sample-data/sample-data-options";
import { useAppDispatch, useAppSelector } from "@editor/store";
import { useValueUpdateGenerator } from "@editor/store/hooks/value-update-generator";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { type Field, fieldActions } from "@editor/store/slices/layout/fields";
import { fieldSelectors } from "@editor/store/slices/layout/fields/fields.selectors";
import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import { useSiteContext } from "@ff-client/contexts/site/site.context";
import { useFieldType } from "@ff-client/queries/field-types";
import { type FormBuilderData, QKForms } from "@ff-client/queries/forms";
import { Implementation } from "@ff-client/types/fields";
import { type Property, PropertyType } from "@ff-client/types/properties";
import { useQueryClient } from "@tanstack/react-query";
import type React from "react";
import { useSelector } from "react-redux";
import {
  htmlTwigChangedLine,
  placeholderTwigChanged,
  savedFieldValue,
} from "./field-twig-warning";
import {
  LocationIntegration,
  LocationRequiredComponents,
} from "./location-integration";

type Props = {
  control?: React.ComponentProps<typeof FormComponent>["control"];
  property: Property;
  field: Field;
  autoFocus?: boolean;
};

export const FieldComponent: React.FC<Props> = ({
  property,
  control,
  field,
  autoFocus,
}) => {
  const dispatch = useAppDispatch();
  const queryClient = useQueryClient();
  const formId = useAppSelector((state) => state.form.id);
  const { current: site } = useSiteContext();
  const type = useFieldType(field.typeClass);
  const {
    getTranslation,
    updateTranslation,
    canUseTranslationValue,
    willTranslate,
  } = useTranslations(field);

  const fieldState = useSelector(fieldSelectors.one(field.uid));
  const allowLegacyFieldAttributeTwig = useSelector(
    formSelectors.settings.namespaces.one(
      "general",
      "allowLegacyFieldAttributeTwig",
    ),
  );
  const allowLegacyHtmlBlockTwig = useSelector(
    formSelectors.settings.namespaces.one(
      "general",
      "allowLegacyHtmlBlockTwig",
    ),
  );
  const context = {
    id: fieldState.id,
    ...(fieldState?.properties || {}),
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
  const renderedValue = canUseTranslationValue(property)
    ? translationEnabledValue
    : value;
  const denied = config.metadata.freeform?.advancedTwigEditWarning;
  const savedBuilder =
    denied && formId
      ? queryClient.getQueryData<FormBuilderData>(QKForms.builder(formId))
      : undefined;
  const savedForm = savedBuilder?.form;
  const translationSiteId = willTranslate(property.handle)
    ? site?.id
    : undefined;
  const fieldLocks = savedBuilder?.twigFieldLocks?.[field.uid];
  const translatedLocks = translationSiteId
    ? fieldLocks?.translations?.[translationSiteId]
    : undefined;
  const handle = property.handle;
  const twigReadOnly =
    handle === "twig"
      ? fieldLocks?.twig
      : (handle === "placeholder" || handle === "content") &&
        (translatedLocks?.[handle] ?? fieldLocks?.[handle]);
  const lockTranslationRemoval =
    (handle === "placeholder" || handle === "content") &&
    (twigReadOnly || fieldLocks?.[handle]);
  const twigEditWarningLine =
    property.flags?.includes("twig-diagnostics:isolated") &&
    property.handle === "content"
      ? htmlTwigChangedLine(
          savedForm,
          field.uid,
          renderedValue,
          Boolean(field.properties?.twig),
          translationSiteId,
        )
      : undefined;
  const checkBasicTwig =
    Boolean(denied) &&
    !twigReadOnly &&
    (twigEditWarningLine !== undefined ||
      (property.handle === "placeholder" &&
        placeholderTwigChanged(
          savedForm,
          field.uid,
          renderedValue,
          translationSiteId,
        )));
  const attributeTwigEditing =
    property.handle === "attributes" &&
    denied &&
    savedForm?.settings.general?.allowLegacyFieldAttributeTwig
      ? {
          locked: translatedLocks?.attributes ?? fieldLocks?.attributes,
          saved: savedFieldValue(
            savedForm,
            field.uid,
            property.handle,
            translationSiteId,
          ),
        }
      : undefined;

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
        value={renderedValue}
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
        (type?.type === "datetime" && property.handle === "clock24h"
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
      autoFocus={autoFocus}
      value={renderedValue}
      property={
        twigReadOnly || lockTranslationRemoval
          ? {
              ...property,
              flags: [
                ...(property.flags ?? []),
                ...(twigReadOnly ? ["twig-readonly"] : []),
                ...(lockTranslationRemoval ? ["twig-lock-translation"] : []),
              ],
            }
          : property
      }
      updateValue={twigReadOnly ? () => {} : generateUpdateHandler(property)}
      errors={field.errors?.[property.handle]}
      context={{
        ...field,
        allowLegacyFieldAttributeTwig,
        allowLegacyHtmlBlockTwig,
        checkBasicTwig,
        attributeTwigEditing,
      }}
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
  return component;
};
