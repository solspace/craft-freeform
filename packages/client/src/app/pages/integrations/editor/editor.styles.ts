import { TabsWrapper } from "@editor/builder/tabs/tabs.styles";
import { scrollBar } from "@ff-client/styles/mixins";
import { borderRadius, spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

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
  border: 1px solid var(--warning-color);
  border-radius: 5px;
  color: var(--warning-color);
`;

export const ActionsWrapper = styled.div`
  position: absolute;
  right: 0;
  top: -44px;
  z-index: 2;
`;

export const EditorTabsWrapper = styled(TabsWrapper)`
  position: absolute;
  left: 0;
  top: -49px;
  z-index: 1;
`;
