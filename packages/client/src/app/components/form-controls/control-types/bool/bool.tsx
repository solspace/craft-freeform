import { LightSwitch } from "@components/elements/lightswitch/lightswitch";
import { Control } from "@components/form-controls/control";
import { TwigReadOnly } from "@components/form-controls/twig-read-only";
import type { ControlType } from "@components/form-controls/types";
import config from "@config/freeform/freeform.config";
import type { BooleanProperty } from "@ff-client/types/properties";
import translate from "@ff-client/utils/translations";
import type React from "react";

import { CheckboxItem, CheckboxWrapper } from "./bool.styles";

const Bool: React.FC<ControlType<BooleanProperty>> = ({
  value: enabled,
  property,
  errors,
  context,
  updateValue,
}) => {
  const adminSensitive = property.flags?.includes("admin-sensitive");
  const twigReadOnly = property.flags?.includes("twig-readonly");
  const isReadonly =
    twigReadOnly ||
    property.flags?.includes("readonly") ||
    property.flags?.includes("as-readonly-in-instance") ||
    (adminSensitive && !config.metadata.freeform.canChangeAdminSettings);

  return (
    <Control
      property={property}
      errors={errors}
      context={context}
      preContent={
        <CheckboxWrapper>
          <CheckboxItem>
            <LightSwitch
              enabled={enabled}
              readOnly={isReadonly}
              ariaLabel={twigReadOnly ? translate(property.label) : undefined}
              adminSensitive={adminSensitive}
              id={adminSensitive ? property.handle : undefined}
              onClick={(enabled) => updateValue(enabled)}
              errors={errors}
            />
          </CheckboxItem>
        </CheckboxWrapper>
      }
    >
      {twigReadOnly && (
        <TwigReadOnly message="Read only because this HTML block contains advanced Twig." />
      )}
    </Control>
  );
};

export default Bool;
