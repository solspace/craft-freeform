import { Dropdown } from "@components/elements/custom-dropdown/dropdown";
import { useRenderContext } from "@components/form-controls/context/render.context";
import { Control } from "@components/form-controls/control";
import { EnvironmentBadge } from "@components/form-controls/environment-badge";
import type { ControlType } from "@components/form-controls/types";
import { useAutosuggestEnvVariables } from "@ff-client/queries/autosuggest";
import type { BooleanEnvProperty } from "@ff-client/types/properties";
import type { ReactNode } from "react";
import styled from "styled-components";
import { useEnvOptions } from "./bool-env.options";

const MenuWidth = styled.div<{ $compact: boolean }>`
  width: ${({ $compact }) => ($compact ? "100%" : "50%")};
  min-width: min(100%, 280px);
  max-width: 100%;
  @media (max-width: 900px) { width: 100%; }
`;

const BoolEnv = ({
  value,
  updateValue,
  property,
  errors,
  context,
}: ControlType<BooleanEnvProperty>): ReactNode => {
  const { size } = useRenderContext();

  const { data, isFetching } = useAutosuggestEnvVariables();
  const options = useEnvOptions();

  if (["", "0", "no", "off"].includes(String(value).toLowerCase())) {
    value = "false";
  } else if (["1", "yes", "on"].includes(String(value).toLowerCase())) {
    value = "true";
  }

  return (
    <Control property={property} errors={errors} context={context}>
      <MenuWidth
        $compact={size === "small"}
        className="freeform-env-control freeform-env-control--select"
      >
        <Dropdown
          value={value}
          options={options}
          onChange={(val) => updateValue(val)}
          loading={isFetching && !data}
          showSelectedIcon
          showHints
        />
        <EnvironmentBadge boolean />
      </MenuWidth>
    </Control>
  );
};

export default BoolEnv;
