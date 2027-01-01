import { builderSettingsDropdowns } from "@ff-client/styles/builder-settings";
import { scrollBar } from "@ff-client/styles/mixins";
import { spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const SectionWrapper = styled.div`
  --ff-section-heading-inset: var(--freeform-sidebar-padding-start);
  display: flex;
  flex-direction: column;

  padding: 0 var(--freeform-sidebar-padding-inline) var(--c-spacing-lg);
  padding-inline-start: var(--ff-section-heading-inset);

  overflow-y: auto;
  overflow-x: hidden;
  ${scrollBar};
`;

export const SectionBlockIcon = styled.span`
  display: grid;
  flex: none;
  place-items: center;
  width: 14px;
  height: 14px;
  fill: currentColor;

  svg {
    display: block;
    width: 100%;
    height: 100%;
  }
`;

export const SectionBlockHeading = styled.div`
  display: flex;
  align-items: center;
  gap: calc(var(--c-spacing-sm) + var(--c-spacing-xs));
  margin-inline: calc(-1 * var(--ff-section-heading-inset, ${spacings.lg}))
    calc(-1 * var(--freeform-sidebar-padding-inline, ${spacings.lg}));
  color: var(--c-text-quiet);
  font-size: var(--c-text-sm);
  font-weight: 700;
  line-height: 1.25;
  text-transform: uppercase;

  &::before, &::after {
    content: "";
    block-size: 1px;
    background: var(--c-color-neutral-border-quiet);
  }

  &::before {
    flex: 0 0 calc(var(--ff-section-heading-inset, ${spacings.lg}) - var(--c-spacing-md));
  }

  &::after {
    flex: 1;
  }
`;

export const SectionBlockContainer = styled.section`
  ${builderSettingsDropdowns};

  display: flex;
  flex-direction: column;
  gap: calc(var(--c-spacing-lg) + var(--c-spacing-md));

  padding-block: ${spacings.lg};
`;

export const SectionBlockWrapper = styled.div`
  &:has(> ${SectionBlockContainer}:empty) { display: none; }

  > ${SectionBlockHeading} { margin-block-start: var(--c-spacing-sm); }

  &:first-child > ${SectionBlockHeading} { display: none; }
`;
