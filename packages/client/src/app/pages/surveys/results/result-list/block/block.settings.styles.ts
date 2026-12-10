import styled from "styled-components";

export const Settings = styled.div`
  grid-area: settings;

  position: relative;
`;

export const SettingsControl = styled.div`
  position: relative;
`;

export const SettingsButton = styled.button`
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  padding: 0;

  @keyframes rotator {
    0% {
      transform: rotate(0deg);
    }
    100% {
      transform: rotate(360deg);
    }
  }

  &.loading svg {
    animation-name: rotator;
    animation-duration: 3s;
    animation-iteration-count: infinite;
    animation-timing-function: linear;
  }
`;

export const DropdownWrapper = styled.div`
  position: absolute;
  left: 0;
  top: calc(100% + 4px);
  z-index: 2;

  width: 150px;
  overflow: hidden;

  border-radius: 5px;
  border: 1px solid var(--c-color-neutral-border-quiet);
  background: var(--c-surface-default);

  box-shadow: rgba(17, 17, 26, 0.1) 5px 5px 8px;
`;

export const DropdownItem = styled.button`
  display: block;
  width: 100%;
  padding: 5px 10px;
  text-align: start;

  background-color: var(--c-surface-default);
  color: var(--c-text-default);
  font-size: 12px;

  transition: background-color 0.2s ease-out;

  &.selected {
    background-color: var(--c-color-accent-fill-quiet);
  }

  &:hover {
    background-color: var(--c-color-neutral-fill-quiet);
    text-decoration: none;
  }
`;
