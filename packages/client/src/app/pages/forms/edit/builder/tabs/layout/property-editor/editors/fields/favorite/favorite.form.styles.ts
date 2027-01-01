import styled from "styled-components";

export const FavoriteFormWrapper = styled.div`
  display: flex;
  flex-direction: column;
  gap: var(--c-spacing-lg);

  ul {
    font-size: var(--c-text-sm);
    line-height: var(--c-leading-normal);
  }
`;

export const ButtonContainer = styled.div`
  display: flex;
  justify-content: flex-end;
`;
