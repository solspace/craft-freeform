import { sectionHeading } from "@ff-client/styles/craft6";
import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import { animated } from "@react-spring/web";
import styled from "styled-components";

export const EditableLabelWrapper = styled.div`
  margin-top: -9px;
  margin-bottom: -9px;

  &.errors {
    span {
      color: ${colors.red500};
    }
  }

  input {
    padding: 7.75px ${spacings.sm};
    font-size: 18px;
    font-weight: bold;

    margin-left: -9px;
  }
`;

export const EditButton = styled(animated.button)`
  position: absolute;
  inset-block-start: 50%;
  inset-inline-end: -25px;
  translate: 0 -50%;
  opacity: 0;

  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  padding: 0;
  border: 0;
  border-radius: var(--c-radius-sm);
  background: transparent;
  color: var(--c-text-quiet);
  cursor: pointer;

  > svg { display: block; }
  &:hover { color: var(--c-text-default); }
  &:focus-visible {
    opacity: 1 !important;
    outline: 2px solid var(--c-color-focus-outline);
    outline-offset: 1px;
  }
`;

export const RemoveButton = styled(animated.button)`
  position: absolute;
  top: 0;
  right: -50px;

  opacity: 0;

  width: 20px;
  height: 20px;

  > svg {
    width: 100%;
    height: 100%;

    color: light-dark(${colors.gray400}, ${colors.muted});
  }
`;

export const LabelElement = styled(animated.h2)`
  ${sectionHeading}
  background: transparent;
  transition: background-color 120ms ease-out;
  &:hover { background: var(--c-color-neutral-fill-quiet); }
  @media (prefers-reduced-motion: reduce) { transition: none; }
  cursor: pointer;

  min-height: 10px;

  margin: 0 0 0 -8px;
  padding: ${spacings.sm} 40px ${spacings.sm} ${spacings.sm};

  border: 0;
  border-radius: ${borderRadius.lg};

  > span {
    position: relative;
    display: inline-block;

    > span:empty:after {
      content: 'No Title';

      color: light-dark(${colors.gray300}, ${colors.muted});
      font-style: italic;
    }
  }
`;
