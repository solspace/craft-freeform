import { FormComponent } from "@components/form-controls";
import { ReviewField } from "@components/form-controls/review-field";
import config from "@config/freeform/freeform.config";
import { useAppDispatch } from "@editor/store";
import { useValueUpdateGenerator } from "@editor/store/hooks/value-update-generator";
import { formActions } from "@editor/store/slices/form";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import type {
  FormSettingNamespace,
  SettingsNamespace,
} from "@ff-client/types/forms";
import type { Property } from "@ff-client/types/properties";
import type React from "react";
import { useSelector } from "react-redux";

import { ConfiguredHeadlessAccess } from "./configured-headless-access";
import { RedirectSecurityField } from "./redirect-security-field";

type Props = {
  definition: FormSettingNamespace;
  property: Property;
};

export const FieldComponent: React.FC<Props> = ({ definition, property }) => {
  const dispatch = useAppDispatch();
  const { handle: namespace, properties } = definition;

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

  const handle = property.handle;
  const isReturnUrl = namespace === "behavior" && handle === "returnUrl";
  const focus = new URLSearchParams(window.location.search).get("ffFocus");

  if (property.flags?.includes("admin-sensitive")) {
    return (
      <ReviewField
        active={handle === "returnUrlAllowedOrigins" && focus === handle}
      >
        <RedirectSecurityField
          property={property}
          value={value}
          updateValue={generateUpdateHandler(property)}
          errors={errors}
        />
      </ReviewField>
    );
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

  const readOnlyReturnUrl =
    isReturnUrl &&
    context.allowAdvancedReturnUrlTwig &&
    typeof value === "string" &&
    /\{[{%#]/.test(value) &&
    !value.includes("{#freeform:basic#}") &&
    !config.metadata.freeform.canEditAdvancedRedirectTwig;

  return (
    <ReviewField active={isReturnUrl && focus === handle}>
      <FormComponent
        value={
          isReturnUrl && typeof value === "string"
            ? value.replaceAll("{#freeform:basic#}", "")
            : value
        }
        property={
          readOnlyReturnUrl
            ? {
                ...property,
                flags: [...(property.flags ?? []), "as-readonly-in-instance"],
              }
            : property
        }
        updateValue={generateUpdateHandler(property)}
        errors={errors}
        context={context}
      />
    </ReviewField>
  );
};
