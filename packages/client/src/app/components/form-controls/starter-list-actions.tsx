import styled from "styled-components";

export const StarterListActions = styled.div`
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 6px;
  > button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    min-height: 28px;
    white-space: nowrap;
    --button-border: 1px solid var(--input-border-color, #b9c6d7);
    background: light-dark(#e4edf6, var(--button-bg, #e4edf6));
    color: var(--text-color, #3f4d5a);
    box-shadow: inset 0 0 0 1px var(--hairline-color, #cdd8e4);
    &:hover:not(:disabled) { background: light-dark(#cdd8e4, var(--button-bg--hover, #cdd8e4)); }
  }
  :root[data-dark-mode="dark"] & > button {
    --button-border: 1px solid transparent;
    --button-border--hover: var(--button-border);
    --button-border--active: var(--button-border);
    box-shadow: none;
    &:focus-visible { box-shadow: var(--focus-ring); }
  }
  svg { display: block; width: 14px; height: 14px; flex: 0 0 14px; }
`;

export const StarterListAddIcon = () => (
  <svg
    aria-hidden="true"
    viewBox="0 0 16 16"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.5"
    strokeLinecap="round"
  >
    <path d="M8 3v10M3 8h10" />
  </svg>
);
