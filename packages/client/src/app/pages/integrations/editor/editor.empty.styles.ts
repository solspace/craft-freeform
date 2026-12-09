import { Link } from "react-router-dom";
import styled from "styled-components";

const stackedMetricsWidth = "43rem";

const statusColors = {
  error: {
    foreground: "var(--c-color-danger-on-normal)",
    border: "var(--c-color-danger-border-normal)",
    fill: "var(--c-color-danger-fill-normal)",
  },
  warning: {
    foreground: "var(--c-color-warning-on-normal)",
    border: "var(--c-color-warning-border-normal)",
    fill: "var(--c-color-warning-fill-normal)",
  },
};

export const StatusPanel = styled.section`
  container-type: inline-size;
`;

export const StatusHeader = styled.div`
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 4px 16px;
  margin-block-end: 14px;

  > h2 {
    margin: 0;
  }
`;

export const StatusDeadlineLink = styled(Link)`
  --deadline-tone: var(--c-text-quiet);

  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--deadline-tone);
  font-size: 14px;
  font-weight: 600;
  overflow-wrap: anywhere;

  &:hover {
    color: var(--deadline-tone);
    text-decoration: underline;
  }

  > i {
    flex: none;
    font-size: 12px;
    line-height: 1;
  }

  time {
    font-weight: 700;
    white-space: nowrap;
  }

  &[data-tone="error"] {
    --deadline-tone: ${statusColors.error.foreground};
  }

  &[data-tone="warning"] {
    --deadline-tone: ${statusColors.warning.foreground};
  }
`;

export const StatusMetrics = styled.div`
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  grid-template-areas: "configured tabs tabs";
  gap: 12px;
  margin: 0 0 14px;

  &[data-has-tabs] {
    margin-block-end: 0;

    > [data-summary],
    [role="tab"]:not([aria-selected="true"]) {
      margin-block-end: 7px;
    }
  }

  > [data-summary="configured"] { grid-area: configured; }

  @container (max-width: ${stackedMetricsWidth}) {
    grid-template-columns: minmax(0, 1fr);
    grid-template-areas: "configured" "tabs";
  }

  @container (max-width: 27rem) {
    gap: 8px;
  }
`;

export const StatusTabCards = styled.div`
  grid-area: tabs;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;

  @container (max-width: 27rem) {
    gap: 8px;
  }
`;

export const StatusHealthyBanner = styled.p`
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border: 1px solid var(--border-success, light-dark(#c0dfcf, #315449));
  border-radius: 8px;
  background: var(--bg-success, light-dark(#eef8f2, #1e352e));
  color: var(--fg-success, light-dark(#247a62, #8fd6bd));
  font-size: 14px;
  font-weight: 600;
  line-height: 20px;

  > i {
    display: grid;
    flex: 0 0 20px;
    place-items: center;
    font-size: 16px;
    line-height: 1;
  }
`;

export const StatusMetric = styled.div`
  --status-tone-color: var(--c-text-quiet);
  --status-tone-border: var(--c-color-border-normal);
  --status-tone-accent: var(--c-color-border-normal);
  --status-tone-fill: var(--c-surface-default);

  display: grid;
  align-content: start;
  gap: 4px;
  min-width: 0;
  padding: 7px 12px 9px;
  border: 1px solid var(--status-tone-border);
  border-block-start: 3px solid var(--status-tone-accent);
  border-radius: 8px;
  background: var(--c-surface-default);
  color: var(--status-tone-color);

  &[data-tone="error"] {
    --status-tone-color: ${statusColors.error.foreground};
    --status-tone-border: ${statusColors.error.border};
    --status-tone-accent: ${statusColors.error.border};
    --status-tone-fill: ${statusColors.error.fill};
  }

  &[data-tone="warning"] {
    --status-tone-color: ${statusColors.warning.foreground};
    --status-tone-border: ${statusColors.warning.border};
    --status-tone-accent: ${statusColors.warning.border};
    --status-tone-fill: ${statusColors.warning.fill};
  }
`;

export const StatusTabCard = styled(StatusMetric).attrs({
  as: "button",
  type: "button",
  role: "tab",
})`
  font: inherit;
  text-align: start;
  cursor: pointer;

  &[data-tone] {
    background-image: linear-gradient(
      to bottom,
      color-mix(in srgb, var(--status-tone-fill) 55%, transparent),
      transparent 65%
    );
  }

  &:enabled:hover:not([aria-selected="true"]) {
    border-color: var(--status-tone-color);
  }

  &[aria-selected="true"] {
    position: relative;
    z-index: 1;
    /* Overlap the panel's top stroke and continue the tab's side borders. */
    margin-block-end: -1px;
    padding-block-end: 10px;
    border-inline-color: var(--status-tone-accent);
    background-color: var(--status-tone-fill);
    border-block-end: 0;
    border-end-start-radius: 0;
    border-end-end-radius: 0;
  }

  &:disabled {
    cursor: default;
  }

  &:focus-visible {
    outline: var(--c-focus-outline-width) solid var(--c-color-focus-outline);
    outline-offset: -4px;
  }
`;

export const StatusMetricBanner = styled.div`
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 16px;
  font-weight: 500;
  line-height: 24px;

  > i {
    display: grid;
    flex: 0 0 24px;
    place-items: center;
    font-size: 17px;
    line-height: 1;
  }

  > dl,
  > .ff-status-tab-copy {
    display: flex;
    flex-wrap: wrap;
    column-gap: 6px;
    min-width: 0;
    margin: 0;
    overflow-wrap: anywhere;
  }

  :is(dt, dd) {
    margin: 0;
  }

  dd,
  .ff-status-tab-value {
    font-variant-numeric: tabular-nums;
  }

  dd {
    order: -1;
  }
`;

export const StatusMetricDetail = styled.small`
  padding-inline-start: 32px;
  color: var(--c-text-quiet);
  font-size: 12px;
  line-height: 1.4;
`;

export const DeadlineDetail = styled.small`
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 3px 6px;
  margin-block-start: 4px;
`;

export const DeadlineCountdown = styled.span<{
  $tone?: "error" | "warning";
}>`
  display: inline-flex;
  align-items: center;
  min-height: 22px;
  padding: 2px 8px;
  border-radius: 999px;
  background-color: var(--c-color-neutral-fill-quiet);
  color: var(--c-text-quiet);
  font-weight: 600;
  line-height: 1.25;
  font-variant-numeric: tabular-nums;

  ${({ $tone }) =>
    $tone === "error" &&
    `
    background-color: ${statusColors.error.fill};
    color: ${statusColors.error.foreground};
  `}

  ${({ $tone }) =>
    $tone === "warning" &&
    `
    background-color: ${statusColors.warning.fill};
    color: ${statusColors.warning.foreground};
  `}
`;

export const StatusSection = styled.section<{ $status: "error" | "warning" }>`
  border: 1px solid ${({ $status }) => statusColors[$status].border};
  border-radius: 8px;
  border-start-end-radius: ${({ $status }) => ($status === "warning" ? 0 : "8px")};
  background: var(--c-surface-default);

  @container (max-width: ${stackedMetricsWidth}) {
    border-start-start-radius: ${({ $status }) => ($status === "error" ? 0 : "8px")};
  }
`;

export const StatusMessage = styled.div`
  color: var(--c-text-default);

  &:focus {
    outline: none;
    box-shadow: none;
  }

  & + & {
    margin-block-start: 5px;
  }
`;

export const StatusTableFrame = styled.div`
  padding: var(--c-spacing-sm) var(--c-spacing-md);
  overflow-x: auto;

  table {
    width: 100%;
    min-width: 37rem;
    border-spacing: 0;
    table-layout: fixed;
  }

  :is(th, td) {
    padding: 9px 8px;
    text-align: start;
    vertical-align: middle;
    overflow-wrap: anywhere;
  }

  thead th {
    background: var(--c-color-neutral-fill-quiet);
    color: var(--c-text-default);
    font-size: 12px;

    &:first-child {
      width: 19%;
      border-start-start-radius: 6px;
    }

    &:nth-child(3) {
      width: 27%;
    }

    &:last-child {
      width: clamp(8rem, 13cqw, 10rem);
      border-start-end-radius: 6px;
    }
  }

  tbody :is(th, td) {
    border-block-start: 1px solid var(--c-color-border-quiet);
  }

  tbody tr:has(${StatusMessage}:focus) {
    background-color: light-dark(
      color-mix(in srgb, var(--c-color-accent-fill-loud) 10%, var(--c-surface-default)),
      color-mix(in srgb, var(--c-color-accent-fill-loud) 20%, var(--c-surface-default))
    );

    @media (forced-colors: active) {
      outline: 2px solid Highlight;
      outline-offset: -2px;
    }
  }

  tbody td > small {
    color: var(--c-text-quiet);
  }
`;

export const StatusTitle = styled.span`
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  color: var(--c-text-default);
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

export const ConnectionErrorLabel = styled.span`
  color: ${statusColors.error.foreground};
`;

export const ConnectionErrorSince = styled.time`
  display: block;
  margin-block-start: 4px;
  color: var(--c-text-quiet);
  font-size: 12px;
`;

export const StatusActions = styled.div`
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
