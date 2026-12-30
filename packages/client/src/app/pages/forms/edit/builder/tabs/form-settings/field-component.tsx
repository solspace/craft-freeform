import { FormComponent } from "@components/form-controls";
import { useTwigWarnings } from "@components/form-controls/twig-warnings";
import config from "@config/freeform/freeform.config";
import { useAppDispatch } from "@editor/store";
import { useValueUpdateGenerator } from "@editor/store/hooks/value-update-generator";
import { formActions } from "@editor/store/slices/form";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import { useQueryFormSettings } from "@ff-client/queries/forms";
import type { SettingsNamespace } from "@ff-client/types/forms";
import { type Property, PropertyType } from "@ff-client/types/properties";
import type React from "react";
import { useSelector } from "react-redux";

import { ConfiguredHeadlessAccess } from "./configured-headless-access";

type Props = {
  namespace: string;
  property: Property;
};

export const FieldComponent: React.FC<Props> = ({ namespace, property }) => {
  const dispatch = useAppDispatch();
  const { data } = useQueryFormSettings();

  const properties = data.find(
    (setting) => setting.handle === namespace,
  ).properties;

  const formErrors = useSelector(formSelectors.errors);
  const form = useSelector(formSelectors.current);
  const settings = useSelector(formSelectors.settings.one(namespace));

  const context: SettingsNamespace = {
    ...settings,
    isNew: form.isNew,
    namespaceType: "settings",
    namespace,
  };

  const { getTranslation, updateTranslation } = useTranslations(context);

  const value = getTranslation(property.handle, context[property.handle]);

  const generateUpdateHandler = useValueUpdateGenerator(
    properties,
    context,
    (handle, value) => {
      if (!updateTranslation(handle, value)) {
        dispatch(
          formActions.modifySettings({
            namespace,
            key: handle,
            value,
          }),
        );
      }
    },
  );

  const errors: string[] | undefined =
    formErrors?.[namespace]?.[property.handle];

  const isOriginSetting =
    namespace === "behavior" && property.handle === "returnUrlAllowedOrigins";
  const usesReturnUrl = context.successBehavior === "redirect-return-url";
  const readOnlyOrigins =
    isOriginSetting &&
    property.type === PropertyType.Textarea &&
    !config.metadata.freeform.canChangeAdminSettings;
  const hasOrigins = typeof value === "string" && !!value.trim();
  const keepOriginsVisible = hasOrigins || !!errors?.length;
  const inspectOrigin = isOriginSetting && usesReturnUrl && !keepOriginsVisible;
  const originWarnings = useTwigWarnings(
    inspectOrigin && typeof context.returnUrl === "string"
      ? context.returnUrl
      : null,
    inspectOrigin ? "return-url-origins" : undefined,
  );
  if (
    isOriginSetting &&
    (!usesReturnUrl || (!keepOriginsVisible && !originWarnings.length))
  ) {
    return null;
  }

  if (namespace === "general" && property.handle === "allowHeadlessAccess") {
    const { canManageHeadlessAccess, configuredHeadlessForms } =
      config.metadata.freeform;
    if (!canManageHeadlessAccess) {
      return null;
    }

    const handle = String(context.handle ?? form.handle);
    if (
      configuredHeadlessForms &&
      Object.hasOwn(configuredHeadlessForms, handle)
    ) {
      return (
        <ConfiguredHeadlessAccess
          label={property.label}
          {...configuredHeadlessForms[handle]}
        />
      );
    }
  }

  const reviewMessage =
    namespace === "behavior" &&
    property.handle === "returnUrl" &&
    !errors?.length
      ? form.returnUrlReviewMessage
      : undefined;
  let fieldProperty = property;
  if (readOnlyOrigins) {
    fieldProperty = {
      ...property,
      readOnlyMessage:
        "Only admins can edit this list. Ask an admin if you need to add or remove a website.",
      flags: [
        ...(property.flags ?? []),
        "as-readonly-in-instance",
        "read-only-badge",
      ],
    };
  } else if (reviewMessage) {
    fieldProperty = {
      ...property,
      messages: [
        ...(property.messages ?? []),
        { type: "warning", message: reviewMessage },
      ],
    };
  }

  return (
    <FormComponent
      value={value}
      property={fieldProperty}
      updateValue={generateUpdateHandler(property)}
      errors={errors}
      context={context}
    />
  );
};
