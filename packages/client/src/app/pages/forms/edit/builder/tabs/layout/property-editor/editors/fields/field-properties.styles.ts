import { shadows } from "@ff-client/styles/variables";
import styled from "styled-components";
import { CloseLink } from "../../property-editor.styles";

export const FieldPropertiesWrapper = styled.div`
  display: flex;
  flex-direction: column;

  height: 100%;
  background: var(--background-color);
`;

export const FieldPropertiesHeader = styled.header`
  display: flex;
  flex: none;
  align-items: center;
  justify-content: space-between;
  gap: var(--c-spacing-md);
  min-height: 48px;
  box-sizing: border-box;
  padding-block: var(--c-spacing-md);
  padding-inline: var(--freeform-sidebar-padding-start) var(--c-spacing-md);
  box-shadow: ${shadows.bottom};

  > .cp-h3 {
    display: flex;
    align-items: center;
    gap: 5px;
    min-width: 0;
    margin: 0;
    overflow-wrap: anywhere;
  }
`;

export const FieldPropertiesActions = styled.div`
  display: flex;
  flex: none;
  align-items: center;
  gap: var(--c-spacing-sm);
`;

export const FieldTypeIcon = styled.span`
  display: grid;
  flex: none;
  place-items: center;
  inline-size: 1.1875rem;
  block-size: 1.1875rem;
  fill: currentColor;

  svg {
    inline-size: 100%;
    block-size: 100%;
  }
`;

export const CloseFieldProperties = styled(CloseLink)`
  position: static;
`;
