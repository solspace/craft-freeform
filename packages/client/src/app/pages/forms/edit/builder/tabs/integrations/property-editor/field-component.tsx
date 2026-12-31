import { FormComponent } from "@components/form-controls";
import { ReviewField } from "@components/form-controls/review-field";
import config from "@config/freeform/freeform.config";
import { RedirectSecurityField } from "@editor/builder/tabs/form-settings/redirect-security-field";
import { useAppDispatch } from "@editor/store";
import { useValueUpdateGenerator } from "@editor/store/hooks/value-update-generator";
import {
  type IntegrationEntry,
  integrationActions,
} from "@editor/store/slices/integrations";
import { type Property, PropertyType } from "@ff-client/types/properties";
import type React from "react";

type Props = {
  integration: IntegrationEntry;
  property: Property;
};

export const FieldComponent: React.FC<Props> = ({ integration, property }) => {
  const dispatch = useAppDispatch();
  const generateUpdateHandler = useValueUpdateGenerator(
    integration.properties,
    integration.values,
    (key, value) => {
      dispatch(
        integrationActions.modify({
          id: integration.id,
          key,
          value,
        }),
      );
    },
  );
  const value = integration.values[property.handle];

  if (property.type === PropertyType.Hidden) {
    return null;
  }

  const focus = new URLSearchParams(window.location.search).get("ffFocus");
  const handle = property.handle;
  const approvalHandle = "allowAdvancedPostForwardingDestinations";
  const hasApproval = integration.values[approvalHandle] === true;
  const errors = integration.errors?.[handle];
  const updateValue = generateUpdateHandler(property);

  if (handle === approvalHandle) {
    if (!integration.enabled && !hasApproval) return null;

    return (
      <ReviewField active={focus === handle}>
        <RedirectSecurityField
          property={property}
          value={value}
          updateValue={updateValue}
          errors={errors}
        />
      </ReviewField>
    );
  }

  const lockUrl =
    handle === "url" &&
    hasApproval &&
    !config.metadata.freeform.canManageRedirectTwig;

  return (
    <ReviewField active={focus === property.handle}>
      <FormComponent
        value={value}
        property={lockUrl ? { ...property, disabled: true } : property}
        updateValue={updateValue}
        errors={errors}
        context={integration}
      />
    </ReviewField>
  );
};
