import { LightSwitch } from "@components/elements/lightswitch/lightswitch";
import config from "@config/freeform/freeform.config";
import type { Property } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import { createElement } from "react";
import styled from "styled-components";

const SecurityField = styled.div`
  box-sizing: border-box;
  width: 100%;
  max-width: 54rem;
  padding: var(--c-spacing-sm);
  border: 1px solid var(--c-color-warning-border-quiet);
  border-radius: var(--c-radius-md, 8px);

  &[data-enabled='true'] {
    background: color-mix(in srgb, var(--c-color-warning-fill-quiet) 32%, transparent);
    border-color: var(--c-color-warning-border-normal);
  }
`;

const AdminBadge = styled.span`
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 20px;
  padding-inline: 6px;
  border: 1px solid var(--c-color-warning-border-normal);
  border-radius: 4px;
  background: var(--c-color-warning-fill-quiet);
  color: var(--c-color-warning-on-quiet);
  font-size: 11px;
  font-weight: 600;
  line-height: 1;
  white-space: nowrap;

  craft-icon {
    display: block;
    width: 12px;
    height: 12px;
  }
`;

type Props = {
  property: Property;
  value: unknown;
  updateValue: (value: string | boolean) => void;
  errors?: string[];
};

export const RedirectSecurityField = ({
  property,
  value,
  updateValue,
  errors,
}: Props) => {
  const { canManageRedirectTwig, advancedSaveRedirectTwigEnabled } =
    config.metadata.freeform;
  const isOrigins = property.handle === "returnUrlAllowedOrigins";
  const isEnabled = !isOrigins && value === true;
  const canEdit =
    canManageRedirectTwig &&
    (property.handle !== "allowAdvancedSaveRedirectTwig" ||
      advancedSaveRedirectTwigEnabled ||
      isEnabled);
  const label = translate(property.label);
  const badge = (
    <AdminBadge slot="heading-suffix">
      {createElement("craft-icon", { name: "shield", "aria-hidden": "true" })}
      {translate("Admin only")}
    </AdminBadge>
  );

  return (
    <SecurityField data-enabled={isEnabled}>
      {createElement(
        "craft-field",
        { label, for: property.handle, id: `${property.handle}-field` },
        badge,
        <div slot="help-text">{translate(property.instructions)}</div>,
        <div slot="input">
          {isOrigins ? (
            createElement(
              "craft-textarea",
              { readonly: !canEdit || undefined },
              <textarea
                id={property.handle}
                aria-label={label}
                aria-invalid={!!errors?.length}
                slot="input"
                value={typeof value === "string" ? value : ""}
                rows={3}
                placeholder="https://events.example.com"
                readOnly={!canEdit}
                onChange={(event) => updateValue(event.currentTarget.value)}
              />,
            )
          ) : (
            <LightSwitch
              id={property.handle}
              label={label}
              enabled={isEnabled}
              readOnly={!canEdit}
              errors={errors}
              onClick={updateValue}
            />
          )}
        </div>,
        errors?.length ? (
          <ul slot="feedback" className="errors" role="alert">
            {errors.map((error) => (
              <li key={error}>{error}</li>
            ))}
          </ul>
        ) : null,
      )}
    </SecurityField>
  );
};
