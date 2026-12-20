import {
  EditableLabelWrapper,
  EditButton,
  LabelElement,
} from "@components/form-controls/control-types/label/label.styles";
import { sectionHeading, textControl } from "@ff-client/styles/craft6";
import { scrollBar } from "@ff-client/styles/mixins";
import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

interface GroupItemWrapperProps {
  $empty: string;
  color?: string;
}

interface EmptyProps {
  $empty: string;
}

export const ManagerWrapper = styled.div`
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  flex: 1;
  min-height: 0;
  overflow: auto;
  background: var(--background-color);

  @container (max-width: 600px) {
    grid-template-columns: minmax(0, 1fr);
    > div {
      overflow: visible;
    }
  }
`;

export const GroupLayout = styled.div`
  background-color: var(--c-surface-default, #fff);
  padding: ${spacings.md};
  border-radius: ${borderRadius.md};
  border: 1px solid var(--c-color-neutral-border-quiet);
`;

export const GroupWrapper = styled.div<EmptyProps>`
  padding: var(--c-spacing-lg);
  display: flex;
  flex-direction: column;
  gap: ${spacings.md};
  overflow-x: hidden;
  overflow-y: auto;
  ${scrollBar};

  &:empty::before {
    content: ${({ $empty }) => `"${$empty}"`};
    display: block;
  }
`;

GroupWrapper.defaultProps = {
  $empty: "Click the 'Add Group' button on the right to begin.",
};

export const GroupType = styled.div`
  flex: 1;
  min-width: 0;
  container-type: inline-size;
`;

export const GroupHeader = styled.div`
  display: flex;
  align-items: center;
  margin-block-end: var(--c-spacing-sm);
  gap: var(--c-spacing-sm);

  ${EditableLabelWrapper} {
    flex: 1;
    min-width: 0;
    margin: 0;
  }

  && ${LabelElement} {
    display: flex;
    align-items: center;
    width: fit-content;
    max-width: 100%;
    padding: 0 var(--c-spacing-xs);
    border-radius: var(--c-form-control-radius);

    > span {
      display: flex;
      align-items: center;
      min-width: 0;
      gap: var(--c-spacing-sm);

      > span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }
    }
  }

  && ${EditButton} {
    display: grid;
    flex: none;
    place-items: center;
    position: static;
    width: 14px;
    height: 14px;
    padding: 0;
    border: 0;
    background: transparent;
    box-shadow: none;
  }

  && ${EditableLabelWrapper} input.text {
    ${textControl}
    max-width: 100%;
  }

  && ${LabelElement}, && ${EditableLabelWrapper} input.text {
    box-sizing: border-box;
    min-height: var(--c-size-control-md);
    margin: 0;
    font-size: var(--c-text-base);
    font-weight: 600;
  }
`;

export const GroupItemWrapper = styled.div<GroupItemWrapperProps>`
  display: grid;
  gap: 6px;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  min-width: 0;
  border-radius: ${borderRadius.md};

  &:empty {
    min-height: 72px;
    padding: ${spacings.md};
    box-sizing: border-box;
    color: ${colors.muted};
    background: ${colors.inputBackground};
    border: 1px dashed ${colors.inputBorder};
  }

  &:empty::before {
    content: ${({ $empty }) => `"${$empty}"`};
    display: block;
    grid-column: 1 / -1;
  }

  @container (max-width: 280px) {
    grid-template-columns: minmax(0, 1fr);
  }

  svg {
    fill: light-dark(${({ color }) => color || colors.black}, ${({ color }) => (!color || /^#(?:000|000000)$|^black$/i.test(color) ? colors.text : color)});
  }

  .remove {
    svg {
      fill: light-dark(${colors.black}, ${colors.text}) !important;
    }
  }
`;

GroupItemWrapper.defaultProps = {
  $empty: "Drag and drop any field here",
  color: colors.text,
};

export const CloseAndMoveWrapper = styled.div`
  fill: currentColor;
  display: flex;
  flex: none;
  gap: var(--c-spacing-xs);
  color: var(--c-text-quiet);

  && > button {
    display: grid;
    place-items: center;
    width: 24px;
    height: 24px;
    padding: 0;
    border: 0;
    border-radius: var(--c-form-control-radius);
    color: inherit;
    background: transparent;
    box-shadow: none;
    cursor: pointer;
    svg { display: block; width: 14px; height: 14px; }
    &:hover {
      color: var(--c-text-default);
      background: var(--c-color-neutral-fill-quiet);
    }
    &.handle { cursor: grab; }
    &.handle:active { cursor: grabbing; }
    &.group-remove:hover {
      color: var(--c-color-danger-on-quiet);
      background: var(--c-color-danger-fill-quiet);
    }
    &:focus-visible {
      outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
      outline-offset: var(--c-focus-outline-offset);
    }
  }
`;

export const FieldListWrapper = styled.div`
  padding: var(--c-spacing-lg);

  overflow-x: hidden;
  overflow-y: auto;
  ${scrollBar};
`;

export const FieldTypes = styled.div<EmptyProps>`
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px;
  min-width: 0;

  svg {
    fill: var(--c-text-default);
  }

  &:empty::before {
    content: ${({ $empty }) => `"${$empty}"`};
    display: block;
    grid-column: 1 / -1;
    padding: var(--c-spacing-md);
    border: 1px dashed var(--c-color-neutral-border-quiet);
    border-radius: var(--c-radius-md);
    color: var(--c-text-quiet);
  }

  @container (max-width: 280px) {
    grid-template-columns: minmax(0, 1fr);
  }
`;

FieldTypes.defaultProps = {
  $empty: "Drag and drop any field here",
};

export const UHFieldWrapper = styled.div`
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: ${spacings.xl};

  padding-top: ${spacings.lg};

  > .unassigned {
    .remove {
      display: none;
    }
  }
`;

export const UHField = styled.div`
  display: flex;
  flex-direction: column;
  gap: ${spacings.md};
  min-width: 0;
  container-type: inline-size;

  h3 {
    ${sectionHeading}
    margin: 0;
  }
`;

export const ColorCircle = styled.button`
  appearance: none;
  width: 20px;
  height: 20px;
  padding: 0;
  border-radius: 50%;
  border: 1px solid var(--c-color-neutral-border-quiet);
  cursor: pointer;
  background-color: light-dark(${({ color }) => color || colors.black}, ${({ color }) => color || colors.text});
  display: block;
  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: var(--c-focus-outline-offset);
  }
`;

export const ColorPickerWrapper = styled.div`
  position: relative;
  flex: 0 0 auto;
`;

export const ColorPopover = styled.div`
  position: absolute;
  inset-block-start: calc(100% + var(--c-spacing-sm));
  inset-inline-start: 0;
  inline-size: max-content;
  z-index: 10;
  padding: ${spacings.sm};
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: ${borderRadius.md};
  background: var(--c-surface-overlay, var(--c-modal-fill));
  box-shadow: var(--c-modal-shadow);
`;

export const ErrorBlock = styled.div`
  color: ${colors.warning};
`;
