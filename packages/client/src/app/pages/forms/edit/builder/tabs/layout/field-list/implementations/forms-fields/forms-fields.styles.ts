import { sectionHeading } from "@ff-client/styles/craft6";
import { spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const FormFieldsWrapper = styled.div`
  display: flex;
  flex-direction: column;
  gap: ${spacings.sm};
`;

export const FormFieldsTitle = styled.h2`
  ${sectionHeading}
  font-size: var(--c-text-base);
  margin: 0;
  padding: 0;
`;

export const FormFieldsContent = styled.div`
  display: flex;
  flex-direction: column;
  gap: ${spacings.sm};

  &[hidden] {
    display: none;
  }
`;

export const FormFieldsToggle = styled.button`
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: ${spacings.sm};
  min-height: var(--c-size-control-md);
  width: 100%;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;

  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: var(--c-focus-outline-offset);
  }
`;

export const FormFieldsChevron = styled.span`
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 1rem;
  height: 1rem;
  font-size: 1rem;
  color: var(--c-text-default);
  transition: transform 0.15s ease;

  craft-icon {
    display: block;
    font-size: inherit;
  }

  [aria-expanded="true"] > & {
    transform: rotate(90deg);
  }
`;
