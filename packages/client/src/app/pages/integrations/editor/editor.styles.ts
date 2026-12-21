import { ControlWrapper } from "@components/form-controls/control.styles";
import { Icon } from "@ff-client/assets/icons/icon";
import { scrollBar } from "@ff-client/styles/mixins";
import { Link } from "react-router-dom";
import styled from "styled-components";
import { integrationStatusColors } from "../integration-status.styles";

export const EditorContainer = styled.div`
  position: relative;
  display: flex;
  flex-direction: column;
  flex: 1;
  min-height: 100%;
`;

export const EditorWrapper = styled.div`
  position: relative;
  z-index: 2;

  display: flex;
  flex-direction: column;
  gap: 24px;

  padding: 12px 16px 24px;
  padding-inline-start: var(--freeform-integration-padding-start);

  flex: 1;
  min-height: 0;

  background: var(--c-surface-default);

  ${ControlWrapper}:has(input.text, textarea.text, [role="combobox"]) {
    max-inline-size: min(100%, 40rem);
  }

  ${scrollBar};

  hr {
    margin: 0;
    margin-inline-start: calc(-1 * var(--freeform-integration-padding-start));
    margin-inline-end: -16px;
    width: auto;
    max-width: none;
    border: 0;
    border-block-start: 1px solid var(--c-color-border-quiet);
  }
`;

export const SettingsWarning = styled.p`
  margin: 0;
  padding: 7px 12px;
  border: 1px solid ${integrationStatusColors.warning.border};
  border-radius: 5px;
  background: ${integrationStatusColors.warning.background};
  color: ${integrationStatusColors.warning.foreground};

  &:has(> svg) {
    display: flex;
    align-items: baseline;
    gap: 8px;
  }

  > svg {
    flex: 0 0 1em;
    width: 1em;
    height: 1em;
    align-self: flex-start;
    margin-top: 0.2em;
    fill: currentColor;
  }

  :where(a) {
    color: inherit;
    font-weight: 600;
    text-decoration: underline;
  }
`;

export const InlineNoticeExternalIcon = styled(Icon).attrs({
  name: "external" as const,
})`
  margin-inline-start: 0.35em;
  font-size: 0.7em;
  vertical-align: 0.08em;
`;

export const IntegrationSwitchLink = styled(Link)`
  display: flex;
  align-items: center;
  gap: 6px;
  width: fit-content;
  max-width: 100%;
  padding: 3px 8px;
  border: 1px solid var(--c-color-success-border-normal);
  border-radius: var(--c-radius-sm);
  background: var(--c-color-success-fill-quiet);
  color: var(--c-color-success-on-quiet);
  font-size: 0.9em;
  line-height: 18px;
  text-decoration: none;

  &:hover {
    background: var(--c-color-success-fill-normal);
    color: var(--c-color-success-on-quiet);
    text-decoration: none;
  }

  &:focus-visible {
    outline: 2px solid currentColor;
    outline-offset: 2px;
  }
`;

export const SettingsWarningSwitchLink = styled(IntegrationSwitchLink)`
  margin-top: 6px;
`;

export const ActionsWrapper = styled.footer`
  flex-shrink: 0;

  #freeform-client-app & {
    padding-inline-start: var(--freeform-integration-padding-start);
  }
`;

export const EditorTabsWrapper = styled.nav`
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  margin: 0;
  padding-inline: var(--freeform-integration-padding-start) 16px;
  border-block-end: 1px solid var(--c-color-border-quiet);

  a {
    padding-block: 8px;
    color: var(--c-text-default);
    border-block-end: 2px solid transparent;
    text-decoration: none;

    &.active {
      border-color: var(--c-color-accent-fill-loud);
      font-weight: 600;
    }
  }
`;
