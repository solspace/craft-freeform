import { editorButton } from "@ff-client/styles/craft6";
import styled, { keyframes } from "styled-components";

const openPopup = keyframes`
  from { opacity: 0; translate: 0 -3px; }
  to { opacity: 1; translate: 0 0; }
`;

export const PopUpWrapper = styled.div`
  position: absolute;
  inset-block-start: calc(100% + var(--c-spacing-md));
  inset-inline-end: 0;
  box-sizing: border-box;
  inline-size: min(16rem, calc(100vw - 2 * var(--c-spacing-lg)));
  padding: var(--c-spacing-lg);
  background: var(--c-modal-fill, var(--c-surface-raised));
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: var(--c-radius-md);
  box-shadow: var(--c-shadow-md);

  @media (prefers-reduced-motion: no-preference) {
    &:not([hidden]) { animation: ${openPopup} 150ms ease-out; }
  }
`;

export const Button = styled.button`
  ${editorButton}
  width: var(--c-size-control-md);
  height: var(--c-size-control-md);
  padding: 0;
  background: transparent;
  border-color: transparent;

  craft-icon {
    --c-icon-size: 1rem;
  }

  craft-icon[variant='light']::part(svg) {
    stroke: currentColor;
    stroke-width: 8;
    stroke-linejoin: round;
  }

  craft-icon[variant='solid'] {
    display: none;
  }

  &:is(:hover, [aria-expanded='true'], [data-saved='true']) {
    craft-icon[variant='light'] { display: none; }
    craft-icon[variant='solid'] { display: inline-flex; }
  }

  &:is(:hover, :focus-visible, [aria-expanded='true'], [data-saved='true']) {
    color: var(--c-color-danger-on-quiet);
  }

  &:is(:hover, [aria-expanded='true']) {
    background: var(--c-color-danger-fill-quiet);
  }
`;

export const FavoriteButtonWrapper = styled.div`
  position: relative;
  z-index: 3;
  display: flex;
`;
