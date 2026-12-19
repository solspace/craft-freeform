import styled from "styled-components";
import { editorButton, primaryEditorButton } from "./styles/craft6";

// Craft owns the screen's surface and outer gutter.
export const AppWrapper = styled.div`
  min-width: 0;

  :where([data-freeform-native]) & :where(.btn) {
    ${editorButton}
    text-decoration: none;
  }

  :where([data-freeform-native]) & :where(.btn.submit) {
    ${primaryEditorButton}
  }

  :where([data-freeform-native]) & :where(.btn.small) {
    min-height: var(--c-size-control-sm);
  }

  :where([data-freeform-native]) & :where(.btn.dashed) {
    border-style: dashed;
  }

  :where([data-freeform-native]) & :where(.btn.disabled) {
    opacity: .5;
  }
`;
