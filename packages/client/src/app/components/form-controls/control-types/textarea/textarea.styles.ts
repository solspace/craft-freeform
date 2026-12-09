import styled from "styled-components";

export const TextArea = styled.textarea`
  &.read-only {
    border: 1px solid var(--c-color-neutral-border-quiet);
    color: var(--c-text-quiet);

    user-select: none;
  }

  :root[data-dark-mode="dark"] &.read-only {
    border-color: var(--input-border-color);
    color: var(--light-text-color);
  }
`;
