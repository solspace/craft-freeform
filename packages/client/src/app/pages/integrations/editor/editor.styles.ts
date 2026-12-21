import { TabsWrapper } from "@editor/builder/tabs/tabs.styles";
import { InlineIcon } from "@ff-client/assets/icons/inline-icon";
import { scrollBar } from "@ff-client/styles/mixins";
import { borderRadius, spacings } from "@ff-client/styles/variables";
import { Link } from "react-router-dom";
import styled from "styled-components";
import { integrationStatusColors } from "../integration-status.styles";

export const EditorContainer = styled.div`
  position: relative;
  height: 100%;
`;

export const EditorWrapper = styled.div`
  position: relative;
  z-index: 2;

  display: flex;
  flex-direction: column;
  gap: 24px;

  padding: ${spacings.xl};

  height: 100%;
  overflow-y: auto;

  background: light-dark(white, var(--pane-bg, #fff));

  border-top-right-radius: ${borderRadius.lg};
  border-bottom-right-radius: ${borderRadius.lg};

  ${scrollBar};

  hr {
    margin: 0;
    margin-inline: calc(var(--xl) * -1);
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

export const InlineNoticeExternalIcon = styled(InlineIcon).attrs({
  name: "external",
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
  border: 1px solid light-dark(#b8dec6, color-mix(in srgb, var(--green-400) 35%, transparent));
  border-radius: ${borderRadius.sm};
  background: light-dark(#eaf7ef, color-mix(in srgb, var(--green-400) 12%, transparent));
  color: light-dark(#18703c, var(--green-400));
  font-size: 0.9em;
  line-height: 18px;
  text-decoration: none;

  &:hover {
    background: light-dark(#d9f0e2, color-mix(in srgb, var(--green-400) 20%, transparent));
    color: light-dark(#18703c, var(--green-400));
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

export const ActionsWrapper = styled.div`
  display: flex;
  align-items: center;
  gap: 6px;
  position: absolute;
  right: 0;
  top: -44px;
  z-index: 2;
`;

export const AddIntegrationButton = styled.button`
  &.btn {
    /* Use Craft's toolbar colors where Freeform replaces the light control defaults. */
    --button-bg: light-dark(var(--ui-control-bg, var(--ui-control-bg-color)), var(--ui-control-bg-color));

    &:is(:hover, :focus):not(:disabled) {
      --button-bg: light-dark(var(--ui-control-bg-hover, var(--ui-control-hover-bg-color)), var(--ui-control-bg-color));
    }

    &:active:not(:disabled) {
      --button-bg: light-dark(var(--ui-control-bg-active, var(--ui-control-active-bg-color)), var(--ui-control-bg-color));
    }
  }
`;

export const EditorTabsWrapper = styled(TabsWrapper)`
  position: absolute;
  left: 0;
  top: -49px;
  z-index: 1;
`;
