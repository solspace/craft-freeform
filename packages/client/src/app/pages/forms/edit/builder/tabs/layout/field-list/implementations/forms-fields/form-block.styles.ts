import { scrollBar } from "@ff-client/styles/mixins";
import { beziers, borderRadius, colors } from "@ff-client/styles/variables";
import { animated } from "@react-spring/web";
import styled from "styled-components";

export const FormTitle = styled.button`
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--c-spacing-sm);
  width: 100%;
  border: 0;
  border-radius: 0;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: pointer;
  padding-block: var(--c-spacing-sm);
  padding-inline: var(--c-spacing-md);
  background: ${colors.elements.dropdown};

  user-select: none;

  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: calc(-1 * var(--c-focus-outline-width));
  }
`;

export const FormName = styled.span`
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
`;

export const FieldListContainer = styled(animated.div)`
  max-height: 0px;
  padding-block: var(--c-spacing-sm);
  padding-inline: var(--c-spacing-md);

  overflow-x: hidden;
  overflow-y: auto;
  ${scrollBar};
`;

const size = 12;
export const ExpandedState = styled.span`
  display: grid;
  flex: none;
  place-items: center;

  height: ${size}px;
  width: ${size}px;
  font-size: ${size}px;

  svg { display: block; }

  transform: rotate(0deg);
  transform-origin: center;
  transition: transform 0.2s ${beziers.easeOut};
`;

export const FormBlockWrapper = styled.div`
  border: 1px solid ${colors.elements.dropdown};
  border-radius: ${borderRadius.md};
  overflow: hidden;

  &.open {
    ${ExpandedState} {
      transform: rotate(90deg);
    }
  }
`;
