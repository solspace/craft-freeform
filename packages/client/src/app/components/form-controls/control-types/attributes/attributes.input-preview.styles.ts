import { colors } from "@ff-client/styles/variables";
import styled from "styled-components";

export const CodeBlock = styled.div`
  padding: var(--c-spacing-sm) var(--c-input-spacing-inline);
  font-family: var(--c-font-mono);
  overflow-wrap: anywhere;
  background: var(--ff-panel-header-bg, var(--c-surface-raised));
  border-block-end: 1px solid var(--c-color-neutral-border-quiet);
`;

export const Name = styled.span`
  color: light-dark(${colors.teal700}, var(--code-attribute-color, #56d4c7));
`;

export const Operator = styled.span`
  color: light-dark(${colors.gray300}, ${colors.muted});
`;

export const Quote = styled.span`
  &:before {
    content: '"';
    color: light-dark(${colors.gray300}, ${colors.muted});
  }
`;

export const Value = styled.span`
  color: ${colors.red300};
`;
