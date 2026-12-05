import { colors } from "@ff-client/styles/variables";
import styled from "styled-components";
import { integrationStatusColors } from "../integration-status.styles";

export const StatusPanel = styled.section`
  container-type: inline-size;

  .ff-integration-all-clear {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
    padding: 12px 16px;
    border: 1px solid light-dark(#bfdfcd, var(--border-success, #315942));
    border-radius: 8px;
    background: light-dark(#edf8f1, var(--bg-success, #1d382b));
    color: light-dark(#226b45, var(--fg-success, #a4e7bf));
    font-weight: 600;
    line-height: 22px;

    > i {
      flex: 0 0 18px;
      font-size: 18px;
      line-height: 1;
      text-align: center;
    }
  }
`;

export const StatusMetrics = styled.dl`
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin: 0 0 14px;

  @container (max-width: 57rem) {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  @container (max-width: 27rem) {
    grid-template-columns: minmax(0, 1fr);
    gap: 8px;
  }
`;

export const StatusMetric = styled.div`
  --status-icon-color: ${colors.muted};
  --status-icon-background: ${colors.secondarySurface};

  display: grid;
  grid-template-columns: 34px minmax(0, 1fr);
  grid-template-areas: "icon label" "icon value";
  align-content: start;
  gap: 2px 12px;
  padding: 12px;
  border: 1px solid ${colors.border};
  border-radius: 8px;
  background: ${colors.surface};

  &[data-tone="error"] {
    --status-icon-color: ${integrationStatusColors.error.foreground};
    --status-icon-background: ${integrationStatusColors.error.background};
    --status-accent-border: ${integrationStatusColors.error.border};
  }

  &[data-tone="warning"] {
    --status-icon-color: ${integrationStatusColors.warning.foreground};
    --status-icon-background: ${integrationStatusColors.warning.background};
    --status-accent-border: ${integrationStatusColors.warning.border};
  }

  &:is([data-tone="error"], [data-tone="warning"]) > dd {
    color: var(--status-icon-color);
  }

  > i {
    grid-area: icon;
    display: grid;
    place-items: center;
    align-self: start;
    width: 34px;
    height: 34px;
    border-radius: 7px;
    background: var(--status-icon-background);
    color: var(--status-icon-color);
    font-size: 16px;
    line-height: 1;
  }

  > dt {
    grid-area: label;
    color: ${colors.muted};
    font-weight: 600;
    line-height: 20px;
  }

  > dd {
    grid-area: value;
    margin: 0;
    color: ${colors.text};
    font-size: 24px;
    font-variant-numeric: tabular-nums;
    font-weight: 650;
    line-height: 28px;
  }

  small {
    display: block;
    margin-block-start: 3px;
    color: ${colors.muted};
    font-size: 12px;
    font-weight: 400;
    line-height: 1.4;
  }
`;

export const StatusDeadlineMetric = styled(StatusMetric)`
  > dd {
    font-size: 18px;
    overflow-wrap: anywhere;
  }

  &[data-tone] {
    border-color: var(--status-accent-border);
    background: color-mix(in srgb, var(--status-icon-background) 50%, ${colors.surface});

    > dd {
      font-size: 24px;
      font-weight: 700;
    }
  }
`;

export const AffectedFormsToggle = styled.button`
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 0;
  border: 0;
  background: transparent;
  color: ${colors.link};
  font: inherit;
  text-align: start;
  text-decoration: none;
  cursor: pointer;

  &:hover,
  &:focus-visible {
    text-decoration: none;

    > span {
      text-decoration: underline;
    }
  }

  > i {
    font-size: 9px;
    line-height: 1;
  }
`;

export const AffectedFormsPanel = styled.section`
  margin-block-end: 14px;
  padding: 12px;
  border: 1px solid ${colors.border};
  border-radius: 8px;
  background: ${colors.surface};

  > h3 {
    margin: 0 0 8px;
    font-size: 14px;
  }

  > p {
    margin: 0;
    color: ${colors.muted};
  }

  > div {
    max-height: 18rem;
    overflow-y: auto;
  }

  table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
  }

  :is(th, td) {
    padding: 8px;
    text-align: start;
    vertical-align: top;
    overflow-wrap: anywhere;
  }

  thead th {
    position: sticky;
    top: 0;
    background: ${colors.secondarySurface};
    color: ${colors.text};
    font-size: 12px;

    &:first-child {
      width: 42%;
      border-start-start-radius: 6px;
    }

    &:last-child {
      width: 24%;
      border-start-end-radius: 6px;
    }
  }

  tbody > tr > :is(th, td) {
    border-block-start: 1px solid ${colors.hairline};
  }

  tbody th {
    font-weight: 600;
  }
`;

export const AffectedFormIntegrationName = styled.span`
  display: inline-flex;
  align-items: center;
  gap: 7px;

  > span[aria-hidden] {
    display: flex;
    flex: 0 0 16px;
  }

  svg {
    display: block;
    width: 16px;
    height: 16px;
  }
`;

export const DeadlineCountdown = styled.span<{
  $tone?: "error" | "warning";
}>`
  color: ${colors.muted};
  font-weight: 600;

  ${({ $tone }) =>
    $tone === "error" &&
    `
    color: light-dark(${colors.red700}, var(--fg-error));
  `}

  ${({ $tone }) =>
    $tone === "warning" &&
    `
    color: ${integrationStatusColors.warning.foreground};
  `}
`;

export const StatusSection = styled.section<{ $status: "error" | "warning" }>`
  --integration-section-foreground: ${({ $status }) => integrationStatusColors[$status].foreground};
  --integration-section-background: ${({ $status }) => integrationStatusColors[$status].background};
  --integration-section-rule: ${({ $status }) => integrationStatusColors[$status].border};

  border: 1px solid var(--integration-section-rule);
  border-radius: 8px;
  background: color-mix(in srgb, var(--integration-section-background) 40%, ${colors.surface});

  & + & {
    margin-block-start: 14px;
  }

  > h3 {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    padding: 8px 12px;
    border-block-end: 1px solid var(--integration-section-rule);
    border-start-start-radius: 7px;
    border-start-end-radius: 7px;
    background: var(--integration-section-background);
    color: ${colors.text};
    font-size: 14px;
    line-height: 20px;

    i,
    svg {
      flex: 0 0 16px;
      width: 16px;
      height: 16px;
      font-size: 16px;
      line-height: 1;
      color: var(--integration-section-foreground);
      fill: currentColor;
    }
  }
`;

export const StatusList = styled.ul`
  margin: 0;
  padding: 0;
  list-style: none;
`;

export const StatusRow = styled.li`
  display: grid;
  grid-template-columns: 10.5rem minmax(0, 1fr) auto;
  grid-template-areas: "provider message actions";
  align-items: center;
  gap: 4px 12px;
  padding: 9px 12px;

  & + & {
    border-block-start: 1px solid ${colors.hairline};
  }

  @container (max-width: 50rem) {
    grid-template-columns: minmax(8rem, 10.5rem) minmax(0, 1fr);
    grid-template-areas: "provider message" ". actions";
    align-items: start;
  }

  @container (max-width: 27rem) {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas: "provider" "message" "actions";
  }
`;

export const StatusTitle = styled.strong`
  grid-area: provider;
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  color: ${colors.text};
  overflow-wrap: anywhere;

  > span {
    display: flex;
    flex: 0 0 16px;
  }

  svg {
    display: block;
    width: 16px;
    height: 16px;
  }
`;

export const StatusMessage = styled.p`
  grid-area: message;
  margin: 0;
  color: ${colors.text};
  overflow-wrap: anywhere;
`;

export const StatusActions = styled.div`
  grid-area: actions;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 6px;

  .btn.small {
    gap: 5px;
    height: 26px;

    > i {
      font-size: 10px;
      line-height: 1;
    }
  }
`;
