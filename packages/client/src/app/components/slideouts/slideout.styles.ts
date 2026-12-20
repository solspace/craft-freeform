import { sectionHeading } from "@ff-client/styles/craft6";
import styled from "styled-components";

export const SlideoutContainer = styled.div`
  display: flex;
  flex-direction: column;
  flex: 1;
  min-height: 0;
  height: 100%;
  container-type: inline-size;
  overflow: hidden;
  color: var(--c-text-default);
  background: var(--c-modal-fill, #fff);

  --background-color: color-mix(in srgb, var(--c-surface-default, #fff) 98%, var(--c-text-default, #2b3549));
`;

export const SlideoutHeader = styled.header`
  && {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--c-spacing-md, 16px);
    flex: 0 0 auto;
    margin: 0;
    padding: var(--c-spacing-lg, 24px);
    border-radius: 0;
    border-bottom: 1px solid var(--c-color-neutral-border-quiet);
    background: var(--c-modal-fill, #fff);
    box-shadow: none;
  }

  && h1 {
    ${sectionHeading}
    margin: 0;
    padding: 0;
  }
`;

export const SlideoutFooter = styled.footer.attrs({
  className: "slideout__footer",
})`
  && {
    flex: 0 0 auto;
    margin: 0;
    padding: var(--c-spacing-md, 16px) var(--c-spacing-lg, 24px);
    border-top: 1px solid var(--c-color-neutral-border-quiet);
    background: var(--c-modal-fill, #fff);
  }
`;
