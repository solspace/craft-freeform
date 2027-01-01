import { LightSwitch } from "@components/elements/lightswitch/lightswitch";
import { ControlBlock } from "@components/form-controls/control.block";
import {
  CheckboxItem,
  CheckboxWrapper,
  TextWrapper,
} from "@components/form-controls/control-types/bool/bool.styles";
import FormInstructions from "@components/form-controls/instructions";
import translate from "@ff-client/utils/translations";
import type { FC } from "react";
import styled from "styled-components";

import type { InputControl } from "../template.modal.types";

const Toggle = styled(CheckboxWrapper)`
  align-items: start;
  column-gap: var(--ff-switch-label-gap);

  label {
    display: flex;
    align-items: center;
    min-block-size: var(--c-size-switch-height, 1.5rem);
    color: var(--c-text-default);
  }
`;

export const BooleanInput: FC<InputControl> = (props) => {
  const { value, label, handle, instructions, onChange } = props;

  return (
    <ControlBlock {...props} label={undefined} instructions={undefined}>
      <Toggle>
        <CheckboxItem>
          <LightSwitch
            label={translate(label)}
            enabled={value}
            onClick={(enabled) => onChange(enabled)}
          />
        </CheckboxItem>
        <TextWrapper onClick={() => onChange(!value)}>
          <label htmlFor={handle}>{translate(label)}</label>
          <FormInstructions instructions={instructions} />
        </TextWrapper>
      </Toggle>
    </ControlBlock>
  );
};
