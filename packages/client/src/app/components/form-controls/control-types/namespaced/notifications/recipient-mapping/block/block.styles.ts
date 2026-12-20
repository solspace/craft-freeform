import { spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const BlockWrapper = styled.div`
  display: grid;
  align-items: start;
  gap: ${spacings.md};

  grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr) minmax(0, 1.5fr) 20px;

  > button {
    min-block-size: var(--c-size-control-md);
  }
`;
