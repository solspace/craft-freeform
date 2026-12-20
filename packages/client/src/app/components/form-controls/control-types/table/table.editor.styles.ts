import { textControl } from "@ff-client/styles/craft6";
import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

import {
  PreviewEditor,
  PreviewEditorContainer,
} from "../../preview/previewable-component.styles";

import { TableColumnTabsWrapper } from "./editor/table.editor.styles";

export const TableEditorWrapper = styled(PreviewEditor)`
  gap: 0;
  padding: 0;
  container-type: inline-size;

  ${PreviewEditorContainer} {
    max-height: none;
  }
`;

export const TableContainer = styled(PreviewEditorContainer)`
  border-radius: ${borderRadius.lg};
  background-color: light-dark(white, var(--pane-bg, #fff));
`;

export const ColumnTabsWrapper = styled(TableColumnTabsWrapper)`
  padding: 0 var(--c-spacing-md, 16px);

  background: transparent;
  border-bottom: 1px solid var(--c-color-neutral-border-quiet);
  box-shadow: none;
`;

export const ColumnEditor = styled.div`
  display: flex;
  flex-direction: column;
  gap: ${spacings.lg};

  padding: ${spacings.lg};
`;

export const ColumnSettings = styled.div`
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto;
  gap: var(--c-spacing-md, 16px);
  align-items: end;

  > div {
    width: auto;
    min-width: 0;
  }

  @container (max-width: 480px) {
    grid-template-columns: minmax(0, 1fr);
  }
`;

export const TabularOptions = styled.table.attrs({
  className: "freeform-ui-table",
})`
  width: 100%;
  border-collapse: collapse;

  thead {
    th {
      padding: 6px;
      padding-inline: 10px !important;
      margin: 0;

      background: var(--ff-panel-header-bg, var(--c-surface-raised));
      border: 1px solid var(--c-color-neutral-border-quiet);
    }
  }
`;

export const Row = styled.tr``;

type CellProps = {
  $width?: number;
  $tiny?: boolean;
};
export const Cell = styled.td<CellProps>`
  box-sizing: border-box;
  width: ${({ $tiny, $width }) =>
    $tiny ? "32px" : $width ? `${$width}px` : "auto"};

  padding: ${({ $tiny }) => ($tiny ? "0 var(--c-spacing-xs) !important" : "0 !important")};

  vertical-align: middle;
  border: 1px solid var(--c-color-neutral-border-quiet);
  background: var(--c-surface-default);

  label {
    display: none;
  }
`;

export const Input = styled.input`
  ${textControl}
  width: 100%;
  height: var(--c-size-control-md);
  border: 0;
  border-radius: 0;
  box-shadow: none;

  &:focus-visible {
    outline-offset: calc(-1 * var(--c-focus-outline-width));
  }

  &::placeholder {
    color: var(--c-text-quiet);
  }

  &:disabled {
    background: #00000004;
    color: light-dark(${colors.gray300}, ${colors.muted});
  }
`;

export const Select = styled.select`
  height: 34px;

  padding: 6px 9px;

  &:focus {
    box-shadow: var(--inner-focus-ring);
  }
`;

export const Button = styled.button.attrs({ type: "button" })`
  display: grid;
  align-items: center;
  justify-content: center;
  inline-size: 24px;
  block-size: 24px;
  margin-inline: auto;
  padding: 0;
  border: 0;
  border-radius: var(--c-form-control-radius);
  background: transparent;
  color: var(--c-text-quiet);
  cursor: pointer;

  &:hover:not(:disabled) {
    background: var(--c-color-neutral-fill-normal);
    color: var(--c-text-default);
  }

  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: var(--c-focus-outline-offset);
  }

  &.handle {
    cursor: move;
  }

  &:disabled {
    cursor: not-allowed;
    opacity: .5;
  }

  > svg {
    display: block;
    inline-size: 14px;
    block-size: 14px;
    fill: currentColor;
  }
`;

export const CenterPoint = styled.div`
  display: flex;
  align-items: center;
  justify-content: center;
`;
