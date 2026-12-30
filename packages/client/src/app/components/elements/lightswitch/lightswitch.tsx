import config from "@config/freeform/freeform.config";
import classes from "@ff-client/utils/classes";
import type { FC } from "react";

import { LightSwitchHandle, LightSwitchWrapper } from "./lightswitch.styles";

type Props = {
  enabled?: boolean;
  readOnly?: boolean;
  adminSensitive?: boolean;
  ariaLabel?: string;
  id?: string;
  errors?: string[];
  onClick?: (enabled: boolean) => void;
};

export const LightSwitch: FC<Props> = ({
  enabled,
  readOnly,
  adminSensitive,
  ariaLabel,
  id,
  errors,
  onClick,
}) => {
  const { is: craftVersion } = config.metadata.craft;
  const isSwitch = adminSensitive || !!ariaLabel;

  return (
    <LightSwitchWrapper
      as={adminSensitive ? "button" : "div"}
      type={adminSensitive ? "button" : undefined}
      id={id}
      role={isSwitch ? "switch" : undefined}
      aria-label={ariaLabel}
      aria-checked={isSwitch ? !!enabled : undefined}
      aria-disabled={isSwitch && readOnly ? true : undefined}
      className={classes(
        enabled && "on",
        errors && "error",
        readOnly && "readonly",
        craftVersion.atLeast("5.8.0") && "craft-5_8",
        adminSensitive && "ff-admin-switch",
      )}
      onClick={() => {
        if (readOnly) {
          return;
        }

        onClick?.(!enabled);
      }}
    >
      <LightSwitchHandle />
    </LightSwitchWrapper>
  );
};
