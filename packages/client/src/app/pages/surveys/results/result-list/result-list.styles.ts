import { spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const Wrapper = styled.ul`
  display: block;

  padding: ${spacings.xl};
  background: var(--c-surface-default);
  color: var(--c-text-default);
`;

export const Container = styled.div`
  display: flex;
  align-items: center;
  gap: ${spacings.md};
  justify-content: space-between;
  margin-bottom: ${spacings.lg};
`;

export const Heading = styled.div`
  position: relative;

  display: block;

  color: var(--c-text-default);
  font-size: 1.5rem;
  font-weight: normal;

  small {
    color: var(--c-text-quiet);
    padding-left: ${spacings.md};
  }
`;
