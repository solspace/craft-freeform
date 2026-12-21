import config from "@config/freeform/freeform.config";
import { useSuspendEscapeStack } from "@ff-client/contexts/escape/escape.context";
import translate from "@ff-client/utils/translations";
import React from "react";
import { createPortal } from "react-dom";
import Skeleton from "react-loading-skeleton";
import styled from "styled-components";

import {
  MetricsTable,
  MetricsTableCell,
  MetricsTableHead,
  MetricsTableHeaderCell,
  MetricsTableRow,
  MetricsTableScroll,
  SectionTitle,
} from "./ai.dashboard.styles";
import {
  createCheckoutSession,
  useAiPlansQuery,
  useAiUsageQuery,
} from "./ai.queries";
import type { PaymentHistory } from "./ai.types";
import { formatAiDate } from "./ai.utils";

const PlansCardsGrid = styled.div`
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
  gap: var(--c-spacing-md);
`;

const PlanCard = styled.section<{ $suggested?: boolean }>`
  border: 1px solid var(--c-color-neutral-border-quiet);
  border-radius: var(--c-radius-md);
  background: var(--c-surface-default);
  padding: var(--c-spacing-md);
  display: flex;
  flex-direction: column;
  gap: var(--c-spacing-md);
  min-inline-size: 0;

  ${({ $suggested }) =>
    $suggested && "border-color: var(--c-color-accent-border-normal);"}
`;

const PlanHeader = styled.div`
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--c-spacing-xs) var(--c-spacing-sm);
`;

const PlanName = styled.h2`
  margin: 0;
  font-size: var(--c-text-lg);
  font-weight: 600;
`;

const PlanDescription = styled.p`
  margin: 0;
  color: var(--c-text-quiet);
  line-height: 1.5;
`;

const PlanMeta = styled.div`
  margin-top: auto;
  display: grid;
  gap: var(--c-spacing-xs);
`;

const PlanPrice = styled.div`
  font-size: var(--c-text-xl);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
`;

const PlanCredits = styled.div`
  color: var(--c-text-quiet);
`;

const PlanButtonRow = styled.div`
  display: flex;
`;

const PaymentHistorySection = styled.section`
  margin-top: var(--c-spacing-lg);
  padding-top: var(--c-spacing-md);
  border-top: 1px solid var(--c-color-neutral-border-quiet);
`;

const PaymentHistoryEmpty = styled.p`
  margin: var(--c-spacing-sm) 0 0;
  color: var(--c-text-quiet);
`;

type CraftDialogElement = HTMLElement & {
  open: boolean;
  dialogElement: HTMLDialogElement | null;
};

const dialogWidth = {
  "--c-dialog-inline-size": "min(74rem, calc(100vw - 2rem))",
  "--c-dialog-max-inline-size": "calc(100vw - 2rem)",
} as React.CSSProperties;

function formatBundlePrice(
  price: number,
  bundleCurrency: string,
  siteCurrency?: string,
): string {
  const locale = config.metadata?.craft?.locale;
  const currency = (siteCurrency || bundleCurrency || "usd").toLowerCase();
  const formatted = locale
    ? price.toLocaleString(locale, {
        maximumFractionDigits: 0,
        minimumFractionDigits: 0,
      })
    : price.toLocaleString();
  if (currency === "eur") return `€${formatted}`;
  if (currency === "usd") return `$${formatted}`;
  return `${formatted} ${currency.toUpperCase()}`;
}

const RECENT_PAYMENTS_LIMIT = 5;
const PAYMENT_HISTORY_SKELETON_ROWS = 2;

function sortPaymentHistoryNewestFirst(
  history: PaymentHistory[] | undefined,
): PaymentHistory[] {
  const list = [...(history ?? [])];
  return list.sort((a, b) => {
    const ta = a.paid_at ? Date.parse(a.paid_at) : 0;
    const tb = b.paid_at ? Date.parse(b.paid_at) : 0;
    return tb - ta;
  });
}

function formatPaymentAmount(
  entry: PaymentHistory,
  displayCurrency: string,
): string {
  const raw = entry.package_price;
  const n =
    typeof raw === "number"
      ? raw
      : typeof raw === "string"
        ? parseFloat(raw)
        : NaN;
  if (raw === undefined || raw === null || Number.isNaN(n)) {
    return "—";
  }

  return formatBundlePrice(Math.round(n), displayCurrency, displayCurrency);
}

function paymentCreditsLabel(entry: PaymentHistory): string {
  const c = entry.credits;
  if (c === undefined || c === null) return "—";
  const n = typeof c === "number" ? c : Number(c);
  if (Number.isNaN(n)) return "—";
  return Number.isInteger(n) ? String(n) : n.toLocaleString();
}

export const AiPlansModal: React.FC<{ closeModal: () => void }> = ({
  closeModal,
}) => {
  const dialog = React.useRef<CraftDialogElement>(null);
  useSuspendEscapeStack();

  React.useLayoutEffect(() => {
    const element = dialog.current;
    if (!element) return;

    let active = true;
    element.addEventListener("craft-before-hide", closeModal);
    void customElements.whenDefined("craft-dialog").then(() => {
      if (active) element.open = true;
    });

    return () => {
      active = false;
      element.removeEventListener("craft-before-hide", closeModal);
      element.open = false;
      element.dialogElement?.close();
    };
  }, [closeModal]);

  const { data: plans, isFetching: isPlansFetching } = useAiPlansQuery();
  const {
    data: usage,
    isPending: isUsagePending,
    isFetching: isUsageFetching,
    isError: isUsageError,
  } = useAiUsageQuery();

  const showPlansSkeleton = isPlansFetching && !plans;
  const showPaymentsSkeleton =
    showPlansSkeleton ||
    (!isUsageError &&
      (isUsagePending || (isUsageFetching && usage === undefined)));

  const recentPayments = React.useMemo(() => {
    return sortPaymentHistoryNewestFirst(usage?.payment_history).slice(
      0,
      RECENT_PAYMENTS_LIMIT,
    );
  }, [usage?.payment_history]);
  const [checkoutBundleKey, setCheckoutBundleKey] = React.useState<
    string | null
  >(null);
  const currencyToUse = plans?.currency ?? "usd";

  return createPortal(
    React.createElement(
      "craft-dialog",
      {
        ref: dialog,
        className: "ff-modal-dialog",
        label: translate("Purchase SolspaceAI Credits"),
        style: dialogWidth,
      },
      <>
        {showPlansSkeleton ? (
          <PlansCardsGrid>
            {Array.from({ length: 5 }).map((_, idx) => (
              <PlanCard key={idx}>
                <strong>
                  <Skeleton width={110} height={14} />
                </strong>
                <p>
                  <Skeleton count={2} />
                </p>
                <div>
                  <Skeleton width={90} height={12} />
                </div>
                <div>
                  <Skeleton width={120} height={12} />
                </div>
                <div>
                  <Skeleton width={110} height={32} />
                </div>
              </PlanCard>
            ))}
          </PlansCardsGrid>
        ) : (
          <PlansCardsGrid>
            {(plans?.bundles ?? []).map((bundle) => (
              <PlanCard key={bundle.key} $suggested={bundle.suggested}>
                <PlanHeader>
                  <PlanName>
                    {(bundle.name || "").trim() || translate("Credit plan")}
                  </PlanName>
                  {bundle.suggested &&
                    React.createElement(
                      "craft-badge",
                      { fill: "blue" },
                      translate("Most Popular"),
                    )}
                </PlanHeader>
                <PlanDescription>
                  {(bundle.description || "").trim() ||
                    translate("Credit package for SolspaceAI usage.")}
                </PlanDescription>
                <PlanMeta>
                  <PlanPrice>
                    {formatBundlePrice(
                      bundle.price,
                      bundle.currency,
                      plans?.currency,
                    )}
                  </PlanPrice>
                  <PlanCredits>
                    <strong>{bundle.credits.toLocaleString()}</strong>{" "}
                    {translate("credits")}
                  </PlanCredits>
                </PlanMeta>
                <PlanButtonRow>
                  {React.createElement(
                    "craft-button",
                    {
                      type: "button",
                      variant: bundle.suggested ? "primary" : "outline",
                      disabled: checkoutBundleKey !== null,
                      loading: checkoutBundleKey === bundle.key,
                      onClick: async () => {
                        if (checkoutBundleKey !== null) return;
                        try {
                          setCheckoutBundleKey(bundle.key);
                          const currentUrl = window.location.href;
                          const res = await createCheckoutSession(
                            currentUrl,
                            currentUrl,
                            bundle.key,
                            plans?.currency,
                          );
                          if (res?.url) {
                            window.location.href = res.url;
                          }
                        } finally {
                          setCheckoutBundleKey(null);
                        }
                      },
                    },
                    translate("Buy now"),
                  )}
                </PlanButtonRow>
              </PlanCard>
            ))}
          </PlansCardsGrid>
        )}
        <PaymentHistorySection>
          <SectionTitle>{translate("Recent Payments")}</SectionTitle>
          {showPaymentsSkeleton ? (
            <MetricsTableScroll>
              <MetricsTable>
                <MetricsTableHead>
                  <tr>
                    <MetricsTableHeaderCell>
                      {translate("Date")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Amount")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Credits")}
                    </MetricsTableHeaderCell>
                  </tr>
                </MetricsTableHead>
                <tbody>
                  {Array.from({ length: PAYMENT_HISTORY_SKELETON_ROWS }).map(
                    (_, idx) => (
                      <MetricsTableRow key={`pay-skel-${idx}`}>
                        <MetricsTableCell>
                          <Skeleton width={100} height={12} />
                        </MetricsTableCell>
                        <MetricsTableCell>
                          <Skeleton width={72} height={12} />
                        </MetricsTableCell>
                        <MetricsTableCell>
                          <Skeleton width={56} height={12} />
                        </MetricsTableCell>
                      </MetricsTableRow>
                    ),
                  )}
                </tbody>
              </MetricsTable>
            </MetricsTableScroll>
          ) : isUsageError ? (
            <PaymentHistoryEmpty>
              {translate("Unable to load payment history.")}
            </PaymentHistoryEmpty>
          ) : recentPayments.length === 0 ? (
            <PaymentHistoryEmpty>
              {translate("No purchases yet.")}
            </PaymentHistoryEmpty>
          ) : (
            <MetricsTableScroll>
              <MetricsTable>
                <MetricsTableHead>
                  <tr>
                    <MetricsTableHeaderCell>
                      {translate("Date")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Amount")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Credits")}
                    </MetricsTableHeaderCell>
                  </tr>
                </MetricsTableHead>
                <tbody>
                  {recentPayments.map((entry, index) => (
                    <MetricsTableRow
                      key={
                        entry.paid_at
                          ? `${entry.paid_at}-${index}`
                          : `payment-${index}`
                      }
                    >
                      <MetricsTableCell>
                        {formatAiDate(entry.paid_at)}
                      </MetricsTableCell>
                      <MetricsTableCell>
                        {formatPaymentAmount(entry, currencyToUse)}
                      </MetricsTableCell>
                      <MetricsTableCell>
                        {paymentCreditsLabel(entry)}
                      </MetricsTableCell>
                    </MetricsTableRow>
                  ))}
                </tbody>
              </MetricsTable>
            </MetricsTableScroll>
          )}
        </PaymentHistorySection>
      </>,
      React.createElement(
        "craft-button",
        {
          type: "button",
          variant: "outline",
          slot: "footer",
          onClick: closeModal,
        },
        translate("Close"),
      ),
    ),
    document.body,
  );
};
