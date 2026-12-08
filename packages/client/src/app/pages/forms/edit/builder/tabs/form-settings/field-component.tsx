import { FormComponent } from "@components/form-controls";
import config from "@config/freeform/freeform.config";
import { useAppDispatch } from "@editor/store";
import { useValueUpdateGenerator } from "@editor/store/hooks/value-update-generator";
import { formActions } from "@editor/store/slices/form";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { useTranslations } from "@editor/store/slices/translations/translations.hooks";
import { changeFormType } from "@editor/store/thunks/form-section";
import { useQueryFormSettings } from "@ff-client/queries/forms";
import type { SettingsNamespace } from "@ff-client/types/forms";
import type { Property } from "@ff-client/types/properties";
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
        if (namespace === "general" && handle === "type") {
          dispatch(changeFormType(String(value)));
          return;
        }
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

  return (
    <FormComponent
      value={value}
      property={property}
      updateValue={generateUpdateHandler(property)}
      errors={errors}
      context={context}
    />
  );
};
