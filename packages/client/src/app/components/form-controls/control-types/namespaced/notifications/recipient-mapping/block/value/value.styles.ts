import { textControl } from "@ff-client/styles/craft6";
import styled from "styled-components";

export const ValueWrapper = styled.div`
  flex-basis: 20%;
`;

export const Input = styled.input`
  ${textControl}

  &:disabled {
    background-color: var(--c-surface-sunken);
    opacity: 1;
  }
`;
