import { scrollBar } from "@ff-client/styles/mixins";
import { spacings } from "@ff-client/styles/variables";
import styled from "styled-components";
import { fieldLayoutBleed } from "../layout/layout.styles";

export const PageWrapper = styled.div`
  display: flex;
  flex: 1 0;
  flex-direction: column;
  gap: ${spacings.md};

  padding-block: ${spacings.sm} ${spacings.xl};
  /* Account for the negative layout margin and the row and field borders. */
  padding-inline: calc(var(--freeform-builder-pane-gutter) + ${fieldLayoutBleed} - ${spacings.md} - 2px)
    calc(var(--cp-container-padding) + ${fieldLayoutBleed} - ${spacings.md} - 2px);

  overflow-y: auto;
  overflow-x: hidden;
  ${scrollBar};
`;
