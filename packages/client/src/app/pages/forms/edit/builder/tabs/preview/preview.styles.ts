import { CurrentValue } from "@components/elements/custom-dropdown/dropdown.styles";
import { Instructions } from "@components/form-controls/control.styles";
import { Sidebar } from "@components/layout/sidebar/sidebar";
import { builderPanePadding } from "@editor/builder/builder.styles";
import { editorButton } from "@ff-client/styles/craft6";
import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const PreviewWrapper = styled.div`
  display: flex;
  height: 100%;
  min-height: 0;
  overflow: hidden;
  background: light-dark(#fff, ${colors.surface});
`;

export const PreviewSidebar = styled(Sidebar)`
  --c-input-fill: var(--freeform-builder-sidebar-input-fill, var(--c-surface-default));

  h2 { margin: 0 0 ${spacings.md}; }
  p { font-size: 13px; line-height: 1.5; }
`;

export const PreviewAssets = styled.details`
  margin-block-start: var(--c-spacing-lg);
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: var(--c-form-control-radius);
  overflow: clip;

  > summary {
    display: flex;
    align-items: center;
    gap: var(--c-spacing-sm);
    min-block-size: var(--c-size-control-md);
    padding: var(--c-spacing-sm) var(--c-spacing-md);
    background: var(--ff-panel-header-bg, var(--c-surface-raised));
    font-weight: 600;
    list-style: none;
    cursor: pointer;

    &::-webkit-details-marker { display: none; }
    &:focus-visible {
      outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
      outline-offset: calc(-1 * var(--c-focus-outline-width));
    }

    craft-icon {
      flex: none;
      color: var(--c-text-quiet);
    }
  }

  &[open] > summary {
    border-block-end: 1px solid var(--c-color-neutral-border-quiet);

    craft-icon { transform: rotate(90deg); }
  }
`;

export const PreviewAssetsContent = styled.div`
  display: grid;
  gap: var(--c-spacing-lg);
  padding: var(--c-spacing-md);

  .preview-assets-intro { display: grid; gap: var(--c-spacing-sm); }

  .preview-assets-intro > p, .preview-assets-note, ${Instructions} {
    margin: 0;
    color: var(--c-text-quiet);
    font-size: var(--c-text-sm);
    line-height: var(--c-leading-normal);
  }

  textarea { box-sizing: border-box; resize: vertical; }

  .preview-assets-note {
    border-block-start: 1px solid var(--c-color-neutral-border-quiet);
    padding-block-start: var(--c-spacing-md);
  }
`;

export const Toolbar = styled.div`
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 16px;
  margin: 20px 0;
  > label { display: flex; flex-direction: column; gap: 6px; font-weight: 600; }
  > label > div { font-weight: 400; }
  > label > p { margin: 0; font-weight: 400; }
  ${CurrentValue} { align-items: center; }
  > button.btn { ${editorButton} }
`;

export const FrameArea = styled.div`
  display: flex;
  flex: 1;
  min-width: 0;
  min-height: 0;
  justify-content: center;
  overflow: hidden;
  ${builderPanePadding};
  padding-block-end: var(--c-spacing-lg);
  background: var(--freeform-builder-canvas, var(--c-surface-default));
`;

export const Frame = styled.iframe`
  display: block;
  box-sizing: content-box;
  flex-shrink: 0;
  height: 100%;
  min-height: 0;
  border: 1px solid ${colors.gray200};
  border-radius: ${borderRadius.lg};
  background: white;
  box-shadow: 0 2px 8px rgb(154 165 177 / 12%);
`;
