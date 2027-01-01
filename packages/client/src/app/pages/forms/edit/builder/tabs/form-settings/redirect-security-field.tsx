import { LightSwitch } from "@components/elements/lightswitch/lightswitch";
import { ReviewField } from "@components/form-controls/review-field";
import type { ControlType } from "@components/form-controls/types";
import config from "@config/freeform/freeform.config";
import type { Property } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import { createElement } from "react";

export const RedirectSecurityField = ({
  property,
  value,
  updateValue,
  errors,
  autoFocus = false,
}: ControlType<Property>) => {
  const {
    canManageRedirectTwig,
    canManageHtmlEmbeds,
    advancedSaveRedirectTwigEnabled,
  } = config.metadata.freeform;
  const id = property.handle;
  const isOrigins = id === "returnUrlAllowedOrigins";
  const isEnabled = !isOrigins && value === true;
  const canEdit =
    (id === "allowHtmlEmbeds" ? canManageHtmlEmbeds : canManageRedirectTwig) &&
    (id !== "allowAdvancedSaveRedirectTwig" ||
      advancedSaveRedirectTwigEnabled ||
      isEnabled);
  const label = translate(property.label);
  const instructionsId = `${id}-instructions`;
  const errorsId = `${id}-errors`;
  const description = errors?.length
    ? `${instructionsId} ${errorsId}`
    : instructionsId;

  const field = (
    <div
      className={`ff-admin-control ff-admin-control--${isOrigins ? "origins" : "switch"}`}
      id={`${id}-field`}
    >
      {!isOrigins && (
        <LightSwitch
          id={id}
          label={label}
          describedBy={description}
          enabled={isEnabled}
          readOnly={!canEdit}
          errors={errors}
          onClick={updateValue}
        />
      )}
      <div className="ff-admin-control-heading">
        <label className="ff-admin-control-label" htmlFor={id}>
          <span>{label}</span>
          {createElement("craft-icon", {
            class: "ff-admin-shield",
            name: "shield-halved",
            "aria-hidden": "true",
          })}
          {!isOrigins &&
            createElement("craft-icon", {
              class: "ff-admin-alert",
              name: "triangle-exclamation",
              "aria-hidden": "true",
            })}
        </label>
        <span className="ff-admin-control-badge">
          {translate("Admin only")}
        </span>
      </div>
      <div className="ff-admin-control-copy">
        <p className="ff-admin-control-instructions" id={instructionsId}>
          {translate(property.instructions)}
        </p>
        {isOrigins &&
          createElement(
            "craft-textarea",
            { readonly: !canEdit || undefined },
            <textarea
              id={id}
              aria-describedby={description}
              aria-invalid={!!errors?.length}
              slot="input"
              value={typeof value === "string" ? value : ""}
              rows={3}
              placeholder="https://events.example.com"
              readOnly={!canEdit}
              onChange={(event) => updateValue(event.currentTarget.value)}
            />,
          )}
        {errors?.length ? (
          <ul id={errorsId} className="ff-admin-control-errors" role="alert">
            {errors.map((error) => (
              <li key={error}>{error}</li>
            ))}
          </ul>
        ) : null}
      </div>
    </div>
  );

  return <ReviewField active={autoFocus}>{field}</ReviewField>;
};
