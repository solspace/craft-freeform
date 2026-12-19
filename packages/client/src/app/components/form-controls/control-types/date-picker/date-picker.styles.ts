import styled from "styled-components";

export const DateTimeRow = styled.div`
  display: flex;
  flex-wrap: wrap;
  gap: var(--c-spacing-md);
  align-items: center;

  > :first-child {
    flex: 0 1 14rem;
    min-inline-size: 0;
  }

  craft-input-time {
    inline-size: 9rem;
    max-inline-size: 100%;
  }
`;

export const TimezoneNote = styled.div`
  margin-block-start: var(--c-spacing-sm);
  color: var(--c-color-neutral-on-normal);
  font-size: .75rem;
`;
