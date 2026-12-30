import { spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const BlockWrapper = styled.div`
  display: grid;
  align-items: start;
  gap: ${spacings.md};

  grid-template-columns: 1.5fr 1fr 1.5fr 20px;

  > button {
    min-height: 34px;
  }
`;
