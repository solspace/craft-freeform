import { primaryEditorButton } from "@ff-client/styles/craft6";
import styled from "styled-components";

export const TransferButton = styled.button`
  ${primaryEditorButton}
`;

export const ImportExportWrapper = styled.div`
  grid-area: content;
  min-width: 0;

  #content.content-pane {
    padding: var(--c-spacing-lg) 0 var(--c-spacing-xl);
    background: var(--c-surface-default);

    input.text, textarea.text, input[type='file'] {
      max-inline-size: min(100%, 40rem);
    }

    > .field {
      margin-block: var(--c-spacing-xl);
    }

    > .field:first-child {
      margin-block-start: 0;
    }

    .heading > label {
      font-weight: 600;
    }

    .field > .input {
      margin-block-start: var(--c-spacing-sm);
    }

    .instructions {
      color: var(--c-text-quiet);
    }
  }
`;
