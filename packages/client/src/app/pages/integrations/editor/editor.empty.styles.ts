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
    border: 1px solid var(--border-success, ${colors.teal300});
    border-radius: 8px;
    background: var(--bg-success, ${colors.teal100});
    color: var(--fg-success, ${colors.teal700});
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
  --status-tone-color: ${colors.muted};
  --status-tone-background: ${colors.secondarySurface};
  --status-tone-edge: ${colors.border};
  --status-metric-wash: ${colors.surface};

  display: grid;
  grid-template-columns: 22px minmax(0, 1fr);
  grid-template-areas: "icon label" "value value";
  align-content: start;
  align-items: center;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid ${colors.border};
  border-block-start: 3px solid var(--status-tone-edge);
  border-radius: 8px;
  background: linear-gradient(145deg, var(--status-metric-wash), ${colors.surface} 82%);

  &[data-tone="configured"] {
    --status-tone-color: var(--fg-success, ${colors.teal700});
    --status-tone-background: var(--bg-success, ${colors.teal100});
    --status-tone-edge: var(--bg-enabled, ${colors.teal550});
  }

  &[data-tone="error"] {
    --status-tone-color: ${integrationStatusColors.error.foreground};
    --status-tone-background: ${integrationStatusColors.error.background};
    --status-accent-border: ${integrationStatusColors.error.border};
  }

  &[data-tone="warning"] {
    --status-tone-color: ${integrationStatusColors.warning.foreground};
    --status-tone-background: ${integrationStatusColors.warning.background};
    --status-accent-border: ${integrationStatusColors.warning.border};
  }

  &:is([data-tone="error"], [data-tone="warning"]) {
    --status-tone-edge: color-mix(in srgb, var(--status-tone-color) 66%, var(--status-tone-background));
  }

  &[data-tone] {
    --status-metric-wash: color-mix(in srgb, var(--status-tone-background) 46%, ${colors.surface});
  }

  > i {
    grid-area: icon;
    display: grid;
    place-items: center;
    width: 22px;
    height: 24px;
    color: var(--status-tone-color);
    font-size: 17px;
    line-height: 1;
  }

  > dt {
    grid-area: label;
    color: ${colors.text};
    font-weight: 600;
    line-height: 20px;
  }

  > dd {
    grid-area: value;
    min-width: 0;
    margin: 0;
    color: var(--status-value-color, ${colors.text});
    font-size: 30px;
    font-variant-numeric: tabular-nums;
    font-weight: 700;
    line-height: 34px;
  }

  &[data-tone] > dd {
    --status-value-color: var(--status-tone-color);
  }

  small {
    display: block;
    margin-block-start: 4px;
    color: ${colors.muted};
    font-size: 12px;
    font-weight: 400;
    line-height: 1.4;
  }
`;

export const StatusDeadlineMetric = styled(StatusMetric)`
  > dd {
    font-size: 20px;
    overflow-wrap: anywhere;
  }

  &[data-tone] {
    border-color: var(--status-accent-border);
    border-block-start-color: var(--status-tone-edge);
    background: color-mix(in srgb, var(--status-tone-background) 54%, ${colors.surface});

    > dd {
      font-size: 30px;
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

  &[aria-expanded="true"] > i {
    color: var(--status-tone-color, ${colors.link});
  }

  > i {
    font-size: 9px;
    line-height: 1;
  }
`;

export const AffectedFormsPanel = styled.section`
  margin-block-end: 14px;
  padding: 12px;
  border: 1px solid color-mix(in srgb, var(--affected-icon-color) 50%, ${colors.surface});
  border-radius: 8px;
  background: ${colors.surface};

  &[data-tone="error"] {
    --affected-icon-color: ${integrationStatusColors.error.foreground};
  }

  &[data-tone="warning"] {
    --affected-icon-color: ${integrationStatusColors.warning.foreground};
  }

  > h3 {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 14px;
    font-size: 14px;

    > i {
      flex: none;
      color: var(--affected-icon-color);
      line-height: 1;
    }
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
