import styled from "styled-components";

export const WysiwygEditorWrapper = styled.div<{ $fullHeight?: boolean }>`
  height: ${({ $fullHeight }) => ($fullHeight ? "100%" : "auto")};
  min-height: 0;

  .tox .tox-edit-area__iframe {
    background: var(--c-surface-default);
  }
`;
