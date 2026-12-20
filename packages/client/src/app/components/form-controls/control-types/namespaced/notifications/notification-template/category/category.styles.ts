import { breakpoints } from "@ff-client/styles/breakpoints";
import { scrollBar } from "@ff-client/styles/mixins";
import styled from "styled-components";

export const TemplateCategoryWrapper = styled.div``;

export const Title = styled.div`
  margin-block-end: var(--c-spacing-md);
  color: var(--c-text-quiet);
  font-size: var(--c-text-sm);
  font-weight: 600;
  line-height: var(--c-leading-normal);
`;

export const TemplateList = styled.ul`
  position: relative;

  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: calc(var(--c-spacing, 0.25rem) * 3);

  max-height: 130px;
  overflow-y: auto;

  ${scrollBar};

  &.has-scroll {
    padding-right: 10px;
  }

  ${breakpoints.desktop.sm} {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  ${breakpoints.desktop.md} {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
`;
