import { borderRadius, colors, spacings } from "@ff-client/styles/variables";
import styled from "styled-components";

export const DashboardWrapper = styled.div`
  padding-block: var(--c-spacing-sm) var(--c-spacing-lg);
`;

export const AiEmptyStatePanel = styled.div.attrs(() => ({
  className: "tablepane",
}))``;

export const AiEmptyStateWrap = styled.div`
  padding: 80px ${spacings.lg} 100px;
  display: flex;
  justify-content: center;
  align-items: center;
`;

export const CardsGrid = styled.div`
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: ${spacings.md};
  margin-bottom: ${spacings.xl};
`;

export const Card = styled.div`
  display: flex;
  flex-direction: column;
  align-items: left;
  padding: ${spacings.xl} ${spacings.lg};
`;

export const CardLabel = styled.div`
  font-size: 14px;
  margin-bottom: ${spacings.xs};
`;

export const CardValue = styled.div`
  font-size: 36px;
  font-weight: 700;
  line-height: 1.2;
`;

export const CreditStatus = styled.span`
  --status-fill: var(--c-color-neutral-fill-quiet);
  --status-text: var(--c-color-neutral-on-quiet);
  display: inline-flex;
  align-items: center;
  gap: var(--c-spacing-sm);
  width: fit-content;
  padding: var(--c-spacing-xs) var(--c-spacing-md);
  border-radius: 999px;
  background: var(--status-fill);
  color: var(--status-text);
  font-size: var(--c-text-sm);
  font-weight: 600;

  &::before {
    content: "";
    flex: 0 0 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--status-dot, currentColor);
  }

  &[data-tone="success"] {
    --status-fill: var(--c-color-success-fill-quiet);
    --status-text: var(--c-color-success-on-quiet);
    --status-dot: ${colors.enabled};
  }

  &[data-tone="warning"] {
    --status-fill: var(--c-color-warning-fill-quiet);
    --status-text: var(--c-color-warning-on-quiet);
  }

  &[data-tone="danger"] {
    --status-fill: var(--c-color-danger-fill-quiet);
    --status-text: var(--c-color-danger-on-quiet);
  }
`;

export const StatusMeta = styled.div`
  color: var(--c-text-quiet);
  font-size: var(--c-text-sm);
`;

export const CreditSummaryCard = styled.section`
  box-sizing: border-box;
  display: grid;
  gap: var(--c-spacing-lg);
  max-inline-size: 680px;
  margin-block-end: var(--c-spacing-xl);
  padding: clamp(16px, 3vw, 28px);
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: var(--c-radius-lg);
  background: linear-gradient(
    125deg,
    color-mix(in oklab, var(--c-surface-default), var(--c-color-accent-on-quiet) 5%),
    var(--c-surface-default) 80%
  );
`;

export const CreditSummaryMain = styled.div`
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--c-spacing-lg);
`;

export const CreditSummaryBalance = styled.div`
  display: flex;
  align-items: center;
  gap: var(--c-spacing-lg);
  min-inline-size: 0;
`;

export const CreditIcon = styled.span`
  display: grid;
  place-items: center;
  flex: 0 0 44px;
  block-size: 44px;
  border-radius: var(--c-radius-md);
  background: var(--c-color-accent-fill-quiet);
  color: var(--c-color-accent-on-quiet);

  craft-icon { display: block; }
`;

export const CreditSummaryValue = styled(CardValue)`
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0 var(--c-spacing-sm);
  font-size: 40px;
  line-height: 1.05;
  font-variant-numeric: tabular-nums;

  small {
    color: var(--c-text-quiet);
    font-size: var(--c-text-md);
    font-weight: 400;
  }
`;

export const CreditSummaryActions = styled.div`
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--c-spacing-md);

  craft-button { flex: none; }
`;

export const CreditMeter = styled.meter`
  appearance: none;
  display: block;
  inline-size: 100%;
  block-size: 7px;
  border: 0;
  border-radius: 999px;
  background: var(--c-color-neutral-fill-quiet);

  &::-webkit-meter-bar {
    border: 0;
    border-radius: inherit;
    background: var(--c-color-neutral-fill-quiet);
  }

  &::-webkit-meter-optimum-value,
  &::-webkit-meter-suboptimum-value,
  &::-webkit-meter-even-less-good-value {
    border-radius: inherit;
    background: var(--c-color-accent-fill-loud);
  }

  &::-moz-meter-bar {
    border-radius: inherit;
    background: var(--c-color-accent-fill-loud);
  }
`;

export const Section = styled.section`
  margin-bottom: ${spacings.xl};

  &:last-child {
    margin-bottom: 0;
  }
`;

export const SectionDescription = styled.p`
  font-size: 14px;
  font-weight: 400;
  color: var(--c-text-quiet);
  margin: 0 0 ${spacings.md};
  padding: 0;
`;

export const SectionTitle = styled.h2`
  font-size: 18px;
  font-weight: 700;
  line-height: 28px;
  margin: 0 0 ${spacings.xs};
  padding: 0;
`;

export const UsageChart = styled.div`
  box-sizing: border-box;
  background: var(--c-surface-default);
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: var(--c-radius-md);
  padding: var(--c-spacing-md);
  height: 260px;
  overflow: hidden;
`;

export const EmptyUsageChart = styled(UsageChart)`
  display: grid;
  place-items: center;
  height: 200px;
  color: var(--c-text-quiet);
  text-align: center;
`;

export const MetricsTableScroll = styled.div`
  overflow-x: auto;
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: var(--c-radius-md);
`;

export const MetricsTable = styled.table.attrs({
  className: "freeform-ui-table",
})`
  width: 100%;
  border-collapse: collapse;
  background: var(--c-surface-default);
  font-size: 14px;
`;

export const MetricsTableHead = styled.thead`
  background: var(--ff-panel-header-bg, var(--c-surface-default));
`;

export const MetricsTableHeaderCell = styled.th.attrs({ scope: "col" })`
  text-align: start;
  padding: var(--c-spacing-sm) var(--c-spacing-lg);
  font-weight: 600;
  border-bottom: 1px solid var(--c-color-border-quiet);
`;

export const MetricsTableRow = styled.tr`
  &:nth-child(even) {
    background: var(--c-color-neutral-fill-quiet);
  }
  & + & {
    border-block-start: 1px solid var(--c-color-border-quiet);
  }
`;

export const MetricsTableCell = styled.td`
  padding: var(--c-spacing-sm) var(--c-spacing-lg);
  white-space: nowrap;
`;

export const MetricsTableEmpty = styled(MetricsTableCell)`
  height: 80px;
  color: var(--c-text-quiet);
  text-align: center;
`;

export const EmptyState = styled.div`
  text-align: center;
  padding: ${spacings.xl} ${spacings.lg};
  background: light-dark(${colors.white}, ${colors.surface});
  border: 0;
  border-radius: ${borderRadius.md};
  color: rgba(0, 0, 0, 0.6);
`;

export const EmptyStateTitle = styled.p`
  font-weight: 600;
  margin: 0 0 ${spacings.sm};
  color: rgba(0, 0, 0, 0.8);
`;

export const EmptyStateActions = styled.p`
  margin-top: ${spacings.md};
`;
