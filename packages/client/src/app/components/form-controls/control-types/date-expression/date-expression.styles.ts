import styled from "styled-components";

export const DateExpressionWrapper = styled.div`
  position: relative;
  width: 100%;

  craft-input {
    display: block;
  }

  input {
    padding-inline-end: var(--c-input-height);
  }
`;

export const CalendarButton = styled.button`
  position: absolute;
  inset-inline-end: 1px;
  inset-block: 1px;
  display: grid;
  place-items: center;
  inline-size: calc(var(--c-input-height) - 2px);
  padding: 0;
  color: var(--c-color-neutral-on-quiet);
  border: 0;
  border-radius: var(--c-input-radius);
  background: transparent;
  cursor: pointer;

  &:hover:not(:disabled) {
    background: var(--c-color-neutral-fill-quiet);
  }

  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: -2px;
  }

  &:disabled {
    opacity: .5;
    cursor: default;
  }
`;
