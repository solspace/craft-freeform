import { createGlobalStyle } from "styled-components";

export const EditorGlobalStyles = createGlobalStyle`
  #freeform-client-app {
    height: calc(100dvh - var(--cp-header-height) - var(--cp-container-padding));
    min-height: 360px;
  }

  #content-main > .cp-content-view:has(> .cp-container > #freeform-client) {
    display: flex;
    flex: 1;
    flex-direction: column;
    min-block-size: 0;
    padding-block-end: 0;

    > .cp-container:has(> #freeform-client) {
      flex: 1;
      min-block-size: 0;
      grid-template-rows: minmax(0, 1fr);
    }

    #freeform-client-app {
      height: 100%;
    }
  }
`;
