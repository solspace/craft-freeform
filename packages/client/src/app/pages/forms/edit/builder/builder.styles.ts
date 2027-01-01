import { textControl } from "@ff-client/styles/craft6";
import styled, { css } from "styled-components";

export const builderPanePadding = css`
  padding-block: var(--freeform-builder-padding-block) var(--c-spacing-xl);
  padding-inline: var(--freeform-builder-pane-gutter) var(--cp-container-padding);
`;

export const BuilderWrapper = styled.div`
  --freeform-builder-padding-block: calc(var(--c-spacing-lg) + var(--c-spacing-md));
  --freeform-builder-pane-gutter: calc(var(--c-spacing-lg) + var(--c-spacing-md));
  /* Add the divider gutter outside the palette's usable width. */
  --freeform-builder-heading-width: calc(300px - var(--c-spacing-md) - var(--c-spacing-sm) + var(--freeform-builder-pane-gutter));
  --freeform-sidebar-width: calc(var(--freeform-builder-heading-width) + var(--cp-container-padding));
  --freeform-sidebar-padding-start: var(--cp-container-padding);
  --freeform-sidebar-padding-inline: var(--freeform-builder-pane-gutter);
  --freeform-builder-sidebar-surface: var(--c-surface-details, var(--c-surface-sunken));
  --freeform-builder-sidebar-input-fill: color-mix(in oklab, var(--c-surface-default) 70%, var(--freeform-builder-sidebar-surface));
  --freeform-builder-canvas: var(--c-surface-default);
  position: relative;

  display: flex;
  flex-direction: column;
  height: 100%;
  min-width: 0;
  min-height: 0;

:where(input.text:not([slot='input']), textarea.text:not([slot='input'])) {
    ${textControl}
  }
`;

export const BuilderContent = styled.div`
  flex: 1;
  min-height: 0;
  margin-inline: calc(-1 * var(--cp-container-padding));
  background: var(--freeform-builder-canvas);
  overflow: hidden;
`;
