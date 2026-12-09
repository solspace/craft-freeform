import { css } from "styled-components";

export const RatingCell = css`
  .ff-rating {
    display: flex;
    flex-wrap: wrap;
    gap: 0.125em;
    margin-block-end: 5px;
    font-size: 200%;

    > span {
      flex: 0 0 1em;
      block-size: 1em;
      background-color: currentColor;
      clip-path: polygon(
        50% 0%, 65% 32%, 100% 38%, 75% 64%, 80% 100%,
        50% 83%, 20% 100%, 25% 64%, 0% 38%, 35% 32%
      );
    }
  }
`;
