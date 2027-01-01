import type { RenderSize } from "@components/form-controls/context/render.context";
import {
  ControlWrapper,
  FormField,
  InstructionLabelRow,
  Instructions,
  LabelGroup,
  LabelInstructionsWrapper,
  toggleInstructionSpacing,
} from "@components/form-controls/control.styles";
import { Label } from "@components/form-controls/label.styles";
import { colors, spacings } from "@ff-client/styles/variables";
import styled, { css } from "styled-components";

type CheckboxWrapperProps = {
  $size?: RenderSize;
};

export const CheckboxWrapper = styled.div<CheckboxWrapperProps>`
  display: flex;
  justify-content: start;
  align-items: center;
  gap: ${spacings.sm};

  label {
    color: ${colors.gray550};
    font-weight: bold;
  }
`;

export const CheckboxItem = styled.div`
  padding: 0 !important;
`;
export const TextWrapper = styled.div`
  ${toggleInstructionSpacing}
`;

export const inlineSwitchLayout = css`
  ${ControlWrapper}:has(> ${FormField} > ${CheckboxWrapper} > ${CheckboxItem}) {
    display: grid;
    grid-template-columns: max-content minmax(0, 1fr);
    align-items: start;
    column-gap: var(--ff-switch-label-gap);

    > ${FormField} {
      grid-area: 1 / 1;
    }

    > ${LabelGroup} {
      grid-area: 1 / 2;
      margin-block-end: 0;

      ${LabelInstructionsWrapper} > :is(${Label}, ${InstructionLabelRow}) {
        min-block-size: var(--c-size-control-sm);
      }

      ${Instructions} {
        margin-block: var(--c-spacing-sm) 0;
        padding-block-end: 0;
      }
    }

    > ul {
      grid-column: 2;
    }
  }
`;
