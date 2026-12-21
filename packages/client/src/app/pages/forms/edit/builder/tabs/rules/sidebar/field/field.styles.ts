import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import { animated } from "@react-spring/web";
import styled from "styled-components";

export const FieldInfo = styled.div`
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: nowrap;
  gap: ${spacings.sm};

  svg {
    width: 16px;
    height: 16px;
    fill: currentColor;
  }
`;

export const Label = styled.label`
  flex: 1;
  display: block;

  padding: 1px 0;
  line-height: 12px;
  font-size: 12px;

  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
`;

export const Icon = styled.div`
  flex: 0 0 auto;

  width: 16px;
  height: 16px;
`;

export const GroupWrapper = styled.div``;

export const FieldWrapper = styled(animated.div)`
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: ${spacings.sm};

  flex: 1;

  overflow: hidden;
  padding: 5px 7px;

  width: 100%;
  height: 100%;

  background: light-dark(${colors.gray100}, ${colors.inputBackground});
  border: 1px solid light-dark(${colors.gray100}, ${colors.border});
  color: ${colors.text};
  border-radius: ${borderRadius.md};

  transition: all 0.2s ease-out;

  &,
  * {
    cursor: pointer;
  }

  &.has-rule:not(.active) {
    border-color: var(--border-success, ${colors.teal550});
    background-color: light-dark(${colors.teal050}, var(--bg-success, ${colors.teal050}));
  }

  &.group {
    background-color: light-dark(${colors.white}, ${colors.surface});
    border-color: ${colors.border};

    > ${FieldInfo} ${Icon} {
      display: none;
    }

    ${GroupWrapper} {
      color: ${colors.gray800};
    }
  }

  &:hover:not(.active, .read-only, .has-rule) {
    background-color: var(--c-color-neutral-fill-quiet);
    border-color: var(--c-color-neutral-border-normal);
    color: var(--c-color-neutral-on-quiet);
  }

  &.has-rule:hover:not(.active, .read-only) {
    background-color: var(--c-color-success-fill-quiet);
    color: var(--c-color-success-on-quiet);
  }

  &.active {
    background-color: light-dark(#5b6573, var(--bg-selection-dark, #5b6573));
    border-color: var(--focus-ring-color, ${colors.border});
    color: white;
  }

  &.is-in-condition {
    position: relative;

    &:after {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      z-index: 2;

      width: 0;
      border-left: 10px solid transparent;
      border-bottom: 10px solid transparent;
      border-left: 10px solid light-dark(transparent, ${colors.gray200});
    }

    &-active:after {
      border-left-color: ${colors.teal550};
    }
  }

  &.read-only {
    &,
    * {
      cursor: default;
    }

  }
`;
