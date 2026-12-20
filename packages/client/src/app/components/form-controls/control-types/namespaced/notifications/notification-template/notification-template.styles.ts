import { Control } from "@components/form-controls/control";
import {
  Instructions,
  LabelGroup,
} from "@components/form-controls/control.styles";
import { animated } from "@react-spring/web";
import styled from "styled-components";

export const NotificationTemplateSelector = styled(animated.div)`
  display: flex;
  flex-direction: column;
  gap: var(--c-spacing-lg);
`;

export const NotificationTemplateControl = styled(Control)`
  &:has(${NotificationTemplateSelector}) {
    > ${LabelGroup} {
      margin-block-end: calc(var(--c-spacing) * 3);
    }

    ${Instructions} {
      margin-block: var(--c-spacing-xs) 0;
    }
  }
`;
