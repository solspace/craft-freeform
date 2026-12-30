import { LightSwitchWrapper } from "@components/elements/lightswitch/lightswitch.styles";
import { colors, spacings } from "@ff-client/styles/variables";
import styled, { css } from "styled-components";

import { Label } from "./label.styles";

export const Instructions = styled.span`
  display: block;

  color: light-dark(${colors.gray300}, ${colors.muted});
  padding-top: 0;
  line-height: 16px;
  font-size: 12px;
  font-style: italic;
  margin: ${spacings.xs} 0;

  &:not(:last-child) {
    padding-bottom: 6px;
  }

  code {
    padding: 1px 4px;
    border-radius: 3px;
    background-color: light-dark(#dfe5ec, var(--ui-control-bg-color));

    font-family: monospace;
    font-style: normal;
    color: ${colors.gray600};
  }
`;

export const toggleInstructionSpacing = css`
  > ${Instructions} {
    margin-block-start: 2px;
  }
`;

export const FormField = styled.div`
  /* Preserve explicit SVG fills, especially outline icons with fill="none". */
  svg:not([fill]) { fill: currentColor; }
  display: flex;
  flex-direction: column;
  gap: ${spacings.sm};

  width: 100%;
  height: 100%;
  margin: 0;
  padding: 0;

  &:has(> [data-ff-twig-read-only]) {
    row-gap: 0;
  }

  &.disabled {
    user-select: none;
    pointer-events: none;
    opacity: 0.5;
  }

  &.align {
    &-start {
      align-items: flex-start;
    }
    &-center {
      align-items: center;
    }
    &-end {
      align-items: flex-end;
    }
  }

  &.justify {
    &-start {
      justify-content: flex-start;
    }
    &-center {
      justify-content: center;
    }
    &-end {
      justify-content: flex-end;
    }
  }
`;

type ControlWrapperProps = {
  $width?: number;
};

export const ControlWrapper = styled.div<ControlWrapperProps>`
  display: flex;
  position: relative;
  flex-direction: column;
  align-items: flex-start;
  justify-content: flex-start;

  width: ${({ $width }) => ($width ? `${$width}%` : "100%")};

  &.ff-admin-toggle:has(.ff-admin-switch) {
    box-sizing: border-box;
    width: calc(
      ${({ $width }) => ($width ? `${$width}%` : "100%")} + 2 * var(--ff-admin-inline-inset)
    );

    &[data-ff-review-focus]:focus-within,
    &:has([role='switch']:focus-visible) {
      outline: 2px solid var(--focus-ring-color, var(--link-color, #3476b8));
      outline-offset: 2px;
    }

    &:not(.size-small) ${Instructions} {
      margin-block: 3px 0;
      color: var(--fg-subtle, var(--light-text-color));
      font-size: 14px;
      font-style: normal;
      line-height: 1.42;
    }

    .ff-admin-toggle-messages {
      --fg-notice: var(--ff-admin-text);
      margin: 6px 0 0;
    }

    ${Instructions}:has(+ .ff-admin-toggle-messages) {
      padding-block-end: 0;
    }
  }

  &.disabled {
    opacity: 0.5;
    user-select: none;
    pointer-events: none;
  }

  &.errors {
    ${Label} {
      color: ${colors.error};
    }

    ${FormField} {
      input,
      textarea,
      select {
        border: 1px solid ${colors.error};
      }

      select {
        background-color: var(--ui-control-bg-color);

        &:hover {
          background-color: var(--ui-control-hover-bg-color);
        }
      }
    }
  }

  &.upsell {
    > * {
      user-select: none;
      pointer-events: none;
      filter: blur(1.3px);
    }

    &:before {
      content: attr(data-upsell);

      position: absolute;
      top: 50%;
      left: 50%;
      z-index: 1;
      transform: translate(-50%, -50%);

      padding: ${spacings.md} ${spacings.xl};

      border: 2px solid ${colors.blue400};
      border-radius: 8px;
      background-color: rgba(255, 255, 255, 0.9);
      box-shadow: 0 2px 6px rgba(31, 41, 51, 0.2);

      font-size: 14px;
      text-align: center;
      color: ${colors.gray700};
    }

    &.size-small:before {
      font-size: 12px;
      left: auto;
      right: 0;
      transform: translate(0, -50%);

      padding: ${spacings.xs} ${spacings.xs};
      width: 120px;
  }

  &.spacing-small {
    padding-top: 6px;
  }

  ::placeholder {
    color: ${colors.gray200};
    font-style: italic;
  }

  .btn {
    background-color: var(--ui-control-bg-color);

    &:hover {
      background-color: var(--ui-control-hover-bg-color);
    }
  }
`;

export const LabelGroup = styled.div`
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: ${spacings.sm};

  width: 100%;

  &:has(${Label}) {
    margin-bottom: 3px;
  }

  &:has(+ ${FormField} > [data-ff-twig-read-only]:only-child) {
    margin-bottom: 0;

    ${Instructions} {
      margin-block-end: 0;
    }
  }
`;

export const LabelInstructionsWrapper = styled.div`
  flex: 1;
  min-width: 0;

  ${LabelGroup}:has(> :first-child ${LightSwitchWrapper}) & {
    ${toggleInstructionSpacing}
  }
`;

export const InstructionLabelRow = styled.div`
  display: flex;
  align-items: center;
  gap: 4px;
`;

export const InstructionHelpButton = styled.button`
  display: grid;
  place-items: center;
  flex: none;
  width: 20px;
  height: 20px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: light-dark(#8a97a5, ${colors.muted});
  opacity: 0.65;
  cursor: pointer;
  transition: color 120ms ease-out, opacity 120ms ease-out;

  &:hover, &:focus { color: light-dark(#3476b8, ${colors.link}); opacity: 1; }
  &:focus-visible { outline: 2px solid light-dark(#3476b8, ${colors.link}); outline-offset: 2px; }
  @media (prefers-reduced-motion: reduce) { transition: none; }
  :root[data-dark-mode="dark"] & {
    > svg > circle[fill="#fff"] { fill: var(--pane-bg); }
    > svg > path[stroke="#fff"] { stroke: var(--pane-bg); }
  }

`;

export const InstructionHelpText = styled.div<{ $open: boolean }>`
  display: grid;
  grid-template-rows: ${({ $open }) => ($open ? "1fr" : "0fr")};
  opacity: ${({ $open }) => ($open ? 1 : 0)};
  visibility: ${({ $open }) => ($open ? "visible" : "hidden")};
  transition:
    grid-template-rows 180ms ease-out,
    opacity 180ms ease-out,
    visibility 0s ${({ $open }) => ($open ? "0s" : "180ms")};

  @media (prefers-reduced-motion: reduce) { transition: none; }

`;

export const InstructionHelpContent = styled.div`
  min-height: 0;
  overflow: hidden;
  > ${Instructions} { margin-top: 6px; color: ${colors.gray500}; }

  ${LabelGroup}:has(> :first-child ${LightSwitchWrapper}) & {
    ${toggleInstructionSpacing}
  }
`;

export const ExtraContent = styled.div``;
