import { colors } from "@ff-client/styles/variables";
import styled from "styled-components";

export const ConnectionChecksPanel = styled.section`
  display: grid;
  gap: 12px;
  margin-block-start: 10px;
  padding: 12px 14px;
  border: 1px solid ${colors.border};
  border-radius: 8px;
  background: ${colors.secondarySurface};
  color: ${colors.text};

  header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 10px;
  }

  .ff-checks-icon {
    display: grid;
    flex: 0 0 34px;
    height: 34px;
    place-items: center;
    border-radius: 7px;
    background: light-dark(#e1ebff, #223451);
    color: ${colors.link};
    font-size: 16px;

    > svg[data-freeform-icon] { line-height: 1; }
  }

  h3 {
    display: flex;
    flex: 1;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 8px;
    margin: 0;
    font-size: 15px;
  }

  .ff-checks-count {
    padding: 1px 8px;
    border-radius: 999px;
    background: ${colors.surface};
    color: ${colors.muted};
    font-size: 12px;
    font-variant-numeric: tabular-nums;
  }

  button.btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 34px;
    min-height: 34px;
    margin-inline-start: auto;
    padding-inline: 10px;
    border-radius: 6px;
    background: light-dark(#e1ebff, #223451);
    color: ${colors.link};
    font-weight: 600;

    &:enabled:hover {
      background: light-dark(#d3e2ff, #2a4066);
    }

    &:disabled {
      background: light-dark(#e9eff6, #2a3545);
      color: ${colors.muted};
      cursor: default;
    }

    > svg[data-freeform-icon] { font-size: 12px; line-height: 1; }
  }

  .ff-checks-progress {
    --ff-scan-color: light-dark(var(--sky-700, #0369a1), var(--sky-300, #7dd3fc));

    display: grid;
    gap: 8px;
    padding: 10px 12px;
    border: 1px solid light-dark(var(--sky-200, #bae6fd), #3b5668);
    border-radius: 7px;
    background: light-dark(var(--sky-050, #f0f9ff), #1c2a34);
    color: var(--ff-scan-color);

    > p {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 13px;
      font-weight: 600;

      > svg[data-freeform-icon] { flex: none; line-height: 1; }
    }
  }

  p { margin: 0; }

  summary {
    display: flex;
    align-items: center;
    gap: 7px;
    width: fit-content;
    color: ${colors.text};
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    list-style: none;

    > svg[data-freeform-icon] { font-size: 10px; line-height: 1; }
    &::-webkit-details-marker { display: none; }
  }

  details[open] > summary > svg[data-freeform-icon] { transform: rotate(180deg); }

  ul {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
    gap: 6px;
    margin: 8px 0 0;
    padding: 0;
    list-style: none;
  }

  li {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 30px;
    padding: 4px 8px;
    border-radius: 5px;
    background: ${colors.surface};
    overflow-wrap: anywhere;
  }

  li > a {
    display: flex;
    flex: 1;
    align-items: center;
    gap: 7px;
    min-width: 0;

    > span, > svg[data-freeform-icon] {
      display: grid;
      flex: 0 0 16px;
      place-items: center;
    }

    svg { width: 14px; height: 14px; }
    > svg[data-freeform-icon] { color: ${colors.muted}; font-size: 12px; line-height: 1; }
  }

  li > small { color: ${colors.muted}; }
`;
