import { builderPanePadding } from "@editor/builder/builder.styles";
import { scrollBar } from "@ff-client/styles/mixins";
import styled from "styled-components";

export const RulesEditorWrapper = styled.div`
  position: relative;

  flex: 1;
  min-width: 0;

  background: var(--freeform-builder-canvas, var(--c-surface-default));
  ${builderPanePadding};

  overflow-x: hidden;
  overflow-y: auto;
  ${scrollBar};

`;
