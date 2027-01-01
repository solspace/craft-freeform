import { primaryEditorButton } from "@ff-client/styles/craft6";
import { borderRadius, spacings } from "@ff-client/styles/variables";
import styled, { css } from "styled-components";

export const TabWrapper = styled.nav`
  position: relative;
  container: builder-header / inline-size;
  --freeform-builder-tab-gap: 24px;
  flex: 0 0 auto;
  min-width: 0;
  width: calc(100% + var(--cp-container-padding) * 2);
  margin-inline: calc(-1 * var(--cp-container-padding));
  overflow: hidden;
  border-bottom: 1px solid var(--c-color-neutral-border-quiet);
`;

export const HeaderRow = styled.div`
  --freeform-builder-header-text-lift: 3px;
  display: grid;
  grid-template: "heading tabs actions" 50px / var(--freeform-builder-heading-width, 300px) minmax(0, 1fr) max-content;
  align-items: center;
  box-sizing: border-box;
  padding-inline: var(--cp-container-padding);

  @container builder-header (max-width: 760px) {
    grid-template: "heading actions" 50px "tabs tabs" 49px / minmax(0, 1fr) max-content;
  }
`;

export const Heading = styled.h1`
  grid-area: heading;
  position: relative;
  inset-block-start: calc(-1 * var(--freeform-builder-header-text-lift));
  margin: 0;
  min-width: 0;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  font-size: 18px;
  font-weight: var(--font-weight-bold, 700);
  line-height: 1.2;
  color: var(--c-text-default);

  @container builder-header (width > 760px) {
    /* Align the heading with the bottom-aligned Craft tabs. */
    inset-block-start: calc(6.5px - var(--freeform-builder-header-text-lift));
  }
`;

export const FormHeading = styled(Heading)`
  display: flex;
  align-items: center;
  gap: var(--c-spacing-md);

  > span:first-child {
    min-inline-size: 0;
    overflow: hidden;
    text-overflow: ellipsis;
  }
`;

export const FormColorDot = styled.span`
  flex: none;
  inline-size: 0.625rem;
  block-size: 0.625rem;
  border-radius: var(--c-radius-full);
  background-color: var(--c-color-neutral-border-normal);
`;

export const TabsRegion = styled.div`
  --c-tab-padding-inline: var(--c-spacing-md);
  --c-tabs-tab-gap: var(--c-spacing-sm);
  grid-area: tabs;
  position: relative;
  min-width: 0;
  align-self: stretch;
  display: flex;
  align-items: center;
`;

const tabDimensions = css`
  display: flex;
  align-items: center;
  gap: var(--c-spacing-sm);
  height: 100%;
  padding-inline: var(--c-tab-spacing-inline, 0);
  border: 0;
  font: inherit;
  font-size: var(--c-tabs-font-size, var(--c-text-base));
  box-sizing: border-box;
  white-space: nowrap;
`;

export const TabsWrapper = styled.div.attrs({ className: "freeform-tabs" })`
  display: flex;
  width: max-content;
  max-width: 100%;
  height: 100%;
  align-self: stretch;
  gap: var(--freeform-builder-tab-gap);
  background: transparent;

  && > a, && > button {
    ${tabDimensions}
    position: relative;
    flex: none;
    border-radius: 0;
    background: transparent;
    color: var(--c-text-default);
    text-decoration: none;

    > span {
      translate: 0 calc(-1 * var(--freeform-builder-header-text-lift));
    }

    &::after {
      content: '';
      position: absolute;
      inset-inline: 0;
      bottom: 0;
      height: var(--c-tab-indicator-block-size, 2px);
      background: transparent;
    }

    &:hover { color: var(--c-text-link); }

    &:focus-visible {
      outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
      outline-offset: calc(-1 * var(--c-focus-outline-width));
    }

    &.active {
      font-weight: var(--c-tab-font-weight-active, 600);
      &::after { background: var(--c-tab-border-active, var(--c-color-accent-fill-loud)); }
    }

    &.errors {
      color: var(--c-color-danger-on-quiet);
      &::after { background: var(--c-color-danger-border-normal); }
    }
  }
`;

export const BuilderTabsWrapper = styled(TabsWrapper)``;

const nativeTabDimensions = css`
  display: flex;
  flex: 0 0 auto;
  font: inherit;
  font-size: var(--c-tabs-font-size, var(--c-text-base));
  white-space: nowrap;

  > craft-tab {
    align-items: center;
    box-sizing: border-box;
    padding-block: calc(var(--c-tab-padding-block, 0.5em) - var(--freeform-builder-header-text-lift))
      calc(var(--c-tab-padding-block, 0.5em) + var(--freeform-builder-header-text-lift));

    &::before {
      translate: 0 calc(-1 * var(--freeform-builder-header-text-lift));
    }
  }
`;

export const NavigationTabs = styled.div.attrs({ className: "main-tabs" })`
  display: flex;
  align-self: end;
  gap: var(--c-tabs-tab-gap);
  /* Keep Craft's native tab height and seat its indicator on the header rule. */
  margin-block-end: 1px;
  /* Align the first label and indicator with the layout divider. */
  margin-inline-start: calc(-1 * var(--c-tab-padding-inline));

  && > a, && > button {
    ${nativeTabDimensions}
    position: relative;
    padding: 0;
    border: 0;
    border-radius: var(--c-radius-md);
    background: transparent;
    color: var(--c-text-default);
    text-decoration: none;

    &:focus-visible {
      outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
      outline-offset: calc(-1 * var(--c-focus-outline-width));
    }

    &.errors {
      color: var(--c-color-danger-on-quiet);

      &::after {
        content: '';
        position: absolute;
        inset-inline: var(--c-tab-padding-inline);
        inset-block-end: var(--c-tab-indicator-inset-block-end, -1px);
        block-size: var(--c-tab-indicator-block-size, 2px);
        background: var(--c-color-danger-border-normal);
        pointer-events: none;
      }
    }
  }
`;

export const TabMeasurements = styled.div`
  display: flex;
  gap: var(--c-tabs-tab-gap);
  position: absolute;
  width: 0;
  height: 0;
  overflow: hidden;
  top: 0;
  inset-inline-start: 0;
  visibility: hidden;
  pointer-events: none;
  > span { ${nativeTabDimensions}; }
`;

export const OverflowMenu = styled.div`
  z-index: 1000;
  min-width: 180px;
  max-width: calc(100vw - 16px);
  max-height: min(70vh, 420px);
  overflow: auto;
  padding: 6px;
  border: 1px solid var(--c-color-neutral-border-normal);
  border-radius: ${borderRadius.md};
  background: var(--c-modal-fill);
  box-shadow: 0 4px 16px rgb(51 64 77 / 18%);

  a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 12px;
    border-radius: ${borderRadius.sm};
    color: var(--c-text-default);
    overflow-wrap: anywhere;
    text-decoration: none;
    &.errors { color: var(--c-color-danger-on-normal); }
    &:hover, &:focus-visible { background: var(--c-color-neutral-fill-quiet); outline: 2px solid var(--link-color); outline-offset: -2px; }
  }
`;

export const SaveButtonWrapper = styled.div`
  --freeform-builder-action-height: var(--c-size-control-md);
  --freeform-builder-action-gap: var(--c-spacing-md, 8px);
  grid-area: actions;
  margin-inline-start: 12px;
  display: flex;
  align-items: center;
  justify-self: end;
  gap: var(--freeform-builder-action-gap);
`;

export const AnimatedEditHistory = styled.div`
  display: grid;
  grid-template-columns: 0fr;
  flex: none;
  /* The strip owns its trailing gap so that it can collapse with the controls. */
  margin-inline-end: calc(-1 * var(--freeform-builder-action-gap));
  transition: grid-template-columns 320ms cubic-bezier(.22, 1, .36, 1);

  &[data-visible="true"] {
    grid-template-columns: 1fr;
  }

  > div {
    display: flex;
    justify-content: flex-end;
    min-inline-size: 0;
    overflow: clip;
    overflow-clip-margin: 4px;
  }

  craft-button-group {
    --c-button-radius: var(--c-radius-full);
    flex: none;
    margin-inline-end: var(--freeform-builder-action-gap);
    opacity: 0;
    transform: scale(.88);
    transition: opacity 180ms ease, transform 380ms cubic-bezier(.22, 1.55, .45, 1);

    &[data-color="violet"] > craft-button {
      border-color: var(--c-color-border-quiet);
      color: var(--c-color-on-quiet);
    }

    > craft-badge::part(badge) {
      border-radius: 0;
    }

    &:not([data-color]) {
      --history-muted-fill: var(--c-color-neutral-fill-quiet);
      --history-muted-border: var(--c-color-neutral-border-quiet);
      --history-muted-color: var(--c-color-neutral-on-normal);

      > craft-badge {
        --c-badge-icon-color: var(--history-muted-color);
        opacity: .5;

        &::part(badge) {
          background-color: var(--history-muted-fill);
          border-color: var(--history-muted-border);
          color: var(--history-muted-color);
        }
      }
    }

    > craft-button, > craft-badge, > craft-badge::part(badge) {
      transition: background-color 180ms ease, border-color 180ms ease, color 180ms ease, opacity 180ms ease;
    }
  }

  &[data-visible="true"] craft-button-group {
    opacity: 1;
    transform: scale(1);
  }

  @media (prefers-reduced-motion: reduce) {
    &, & craft-button-group, & craft-button, & craft-badge, & craft-badge::part(badge) {
      transition: none;
    }
  }
`;

export const SaveButton = styled.button`
  && {
    ${primaryEditorButton}
    --freeform-save-padding: var(--c-form-control-spacing-inline, 8px);
    box-sizing: border-box;
    flex: none;
    inline-size: calc(var(--freeform-save-label-width) + 2 * var(--freeform-save-padding) + 2px);
    height: var(--freeform-builder-action-height, 36px);
    min-height: var(--freeform-builder-action-height, 36px);
    padding-block: 0;
    padding-inline: var(--freeform-save-padding);
    border-radius: var(--c-form-control-radius);
    font-size: var(--c-text-base);
    font-weight: 600;
    line-height: var(--c-leading-normal);
    display: inline-flex;
    align-items: center;
    justify-content: center;

    &[data-save-status="idle"] {
      --freeform-save-padding: calc(var(--c-form-control-spacing-inline, 8px) + 2px);
    }

    > .save-button-label {
      flex: none;
      display: inline-flex;
      align-items: center;
      gap: var(--c-spacing-sm);
      white-space: nowrap;
    }

    craft-icon {
      --c-icon-size: 1em;
      color: inherit;
    }

    @media (prefers-reduced-motion: no-preference) {
      transition: inline-size 350ms cubic-bezier(.25, 1.4, .45, 1);
    }

    .save-spinner { display: inline-flex; inline-size: 1em; block-size: 1em; }
    .save-spinner svg { inline-size: 100%; block-size: 100%; }
  }
`;

export const HistoryControls = styled.div`
  display: flex;
  align-items: center;
  gap: 0;
`;

export const HistoryButton = styled.button`
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  width: var(--freeform-builder-action-height, 32px);
  height: var(--freeform-builder-action-height, 32px);
  flex: 0 0 var(--freeform-builder-action-height, 32px);
  padding: 0;
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: 0;
  background: transparent;
  color: var(--c-color-neutral-on-quiet);
  cursor: pointer;

  svg {
    width: 16px;
    height: 16px;
  }

  & + & {
    margin-inline-start: -1px;
  }

  &:first-child {
    border-start-start-radius: var(--c-form-control-radius);
    border-end-start-radius: var(--c-form-control-radius);
  }

  &:last-child {
    border-start-end-radius: var(--c-form-control-radius);
    border-end-end-radius: var(--c-form-control-radius);
  }

  &:hover:not(:disabled) {
    background: color-mix(
      in oklab,
      var(--c-color-neutral-fill-quiet),
      var(--c-color-mix-hover)
    );
  }

  &:active:not(:disabled) {
    background: color-mix(
      in oklab,
      var(--c-color-neutral-fill-quiet),
      var(--c-color-mix-active)
    );
  }

  &:focus-visible {
    z-index: 1;
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: var(--c-focus-outline-offset);
  }

  &:disabled {
    opacity: 0.5;
    cursor: default;
  }
`;

export const SubmissionsShortcut = styled.a`
  display: inline-flex;
  align-items: center;
  font-size: var(--c-text-base);
  white-space: nowrap;
  min-block-size: var(--freeform-builder-action-height);
  padding-inline: var(--c-spacing-sm);
  color: var(--c-text-quiet);
  text-decoration: none;

  &:hover {
    color: var(--c-text-link);
    text-decoration: underline;
  }

  @container builder-header (max-width: 1100px) {
    display: none;
  }
`;

export const BetaLabel = styled.span`
  color: var(--c-text-default);
  font-size: 9px;
  margin-left: ${spacings.xs};
  font-weight: bold;
  transform: translateY(-4px);
  display: inline-block;
  line-height: 1;
`;
