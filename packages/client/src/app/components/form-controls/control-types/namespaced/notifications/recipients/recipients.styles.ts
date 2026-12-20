import { AddButtonArea } from "@components/elements/add-button-area/add-button-area";
import { textControl } from "@ff-client/styles/craft6";
import { labelText } from "@ff-client/styles/mixins";
import { borderRadius, colors } from "@ff-client/styles/variables";
import styled from "styled-components";

export const RecipientEditor = styled.div`
  display: flex;
  flex-direction: column;
  gap: 0;
  width: 100%;
  min-width: 0;
`;

export const RecipientWrapper = styled.ul`
  width: 100%;
  margin: 0;
  padding: 0;
  list-style: none;
`;

export const AddRecipientButton = AddButtonArea;

export const InlineAddRecipientButton = styled.button`
  display: inline-flex;
  flex: none;
  align-self: center;
  align-items: center;
  gap: var(--c-spacing-xs);
  margin-inline-end: var(--c-spacing-xs);
  padding: var(--c-spacing-xs) var(--c-spacing-sm);
  border: 0;
  border-radius: var(--c-radius-sm);
  background: transparent;
  color: var(--c-text-link);
  font: inherit;
  font-size: var(--c-text-sm);
  white-space: nowrap;
  cursor: pointer;

  &:hover {
    background-color: var(--c-color-neutral-fill-quiet);
  }

  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
  }
`;

export const Icon = styled.div`
  display: flex;
  justify-content: center;
  align-items: center;

  flex-shrink: 0;
  flex-basis: 40px;

  border-inline-end: 1px solid ${colors.inputBorder};
  background-color: ${colors.gray050};

  ${labelText};
  font-weight: normal;

  svg {
    width: 16px;
    height: 16px;
  }
`;

export const EmailInput = styled.input`
  ${textControl}
  font-family: var(--c-font-mono);
  flex-grow: 1;
  min-width: 0;

  border: none;
  border-radius: 0;
  outline: none;
  min-height: 100% !important;

  background-color: light-dark(transparent, ${colors.inputBackground});
  color: ${colors.text};

  &:focus,
  &:focus-visible {
    outline: none;
    box-shadow: none !important;
  }

  &::placeholder {
    color: light-dark(${colors.gray200}, ${colors.muted});
  }
`;

export const Button = styled.button`
  display: flex;
  align-self: center;
  align-items: center;
  justify-content: center;
  flex: 0 0 var(--c-size-control-sm);
  block-size: var(--c-size-control-sm);
  margin-inline: var(--c-spacing-xs);
  padding: 0;
  border: 0;
  border-radius: var(--c-radius-sm);
  color: var(--c-text-quiet);
  background: transparent;
  cursor: pointer;
  opacity: 0;

  &:hover,
  &:focus-visible {
    color: var(--c-color-danger-on-quiet);
    background-color: var(--c-color-danger-fill-quiet);
  }

  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: -1px;
  }

  svg {
    width: 14px;
    height: 14px;
  }
`;

export const RecipientItem = styled.li`
  &:focus-within {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: -1px;
  }
  display: flex;
  justify-content: space-between;
  gap: 0;

  overflow: hidden;
  background-color: ${colors.inputBackground};
  border: 1px solid light-dark(rgba(96, 125, 159, 0.25), ${colors.inputBorder});

  &:hover, &:focus-within {
    ${Button} {
      opacity: 1;
    }
  }

  &:not(:last-child) {
    border-bottom: none;
  }

  &:first-child {
    border-top-left-radius: ${borderRadius.lg};
    border-top-right-radius: ${borderRadius.lg};
  }

  &:last-child {
    border-bottom-left-radius: ${borderRadius.lg};
    border-bottom-right-radius: ${borderRadius.lg};
  }
`;

export const RecipientList = styled(RecipientEditor)``;
