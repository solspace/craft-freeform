import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { EmptyBlock } from "@components/empty-block/empty-block";
import { HeaderContainer } from "@components/layout/blocks/header-container";
import config, { Edition } from "@config/freeform/freeform.config";
import EmptyIcon from "@ff-client/app/pages/forms/edit/builder/tabs/integrations/property-editor/empty.icon";
import translate from "@ff-client/utils/translations";
import axios from "axios";
import React from "react";
import Skeleton from "react-loading-skeleton";
import { Link } from "react-router-dom";

import solspaceAiIcon from "../../../../../plugin/src/Integrations/AI/SolspaceAI/icon.svg";
import { SettingsLayout } from "../settings/settings.layout";

import {
  AiEmptyStatePanel,
  AiEmptyStateWrap,
  CardLabel,
  CreditIcon,
  CreditMeter,
  CreditStatus,
  CreditSummaryActions,
  CreditSummaryBalance,
  CreditSummaryCard,
  CreditSummaryMain,
  CreditSummaryValue,
  DashboardWrapper,
  MetricsTable,
  MetricsTableCell,
  MetricsTableEmpty,
  MetricsTableHead,
  MetricsTableHeaderCell,
  MetricsTableRow,
  MetricsTableScroll,
  Section,
  SectionDescription,
  SectionTitle,
  StatusMeta,
  UsageChart,
} from "./ai.dashboard.styles";
import { AiIntroduction } from "./ai.introduction";
import { AiPlansModal } from "./ai.modal.plans";
import { useAiUsageQuery } from "./ai.queries";
import { formatAiDate, formatAiDateTime } from "./ai.utils";

const AiUsageChart = React.lazy(() => import("./ai.usage-chart"));

const AI_INTEGRATION_PATH = "/integrations/ai/SolspaceAIV1";
const creditStatusTones: Record<string, string> = {
  "Free trial": "success",
  Active: "success",
  "Low credits": "warning",
  "Out of credits": "danger",
};

type AiSettingsEmptyProps = {
  title: string;
  subtitle: string;
  iconFade?: boolean;
  children?: React.ReactNode;
};

const AiSettingsEmpty: React.FC<AiSettingsEmptyProps> = ({
  title,
  subtitle,
  iconFade,
  children,
}) => (
  <AiEmptyStatePanel>
    <AiEmptyStateWrap>
      <EmptyBlock
        title={title}
        subtitle={subtitle}
        icon={<EmptyIcon />}
        iconFade={iconFade}
      >
        {children}
      </EmptyBlock>
    </AiEmptyStateWrap>
  </AiEmptyStatePanel>
);

export const AiDashboard: React.FC = () => {
  const [showPlans, setShowPlans] = React.useState(false);
  const closePlans = React.useCallback(() => setShowPlans(false), []);

  const isProEdition = config.editions.is(Edition.Pro);
  const { data, isFetching, error, isError } = useAiUsageQuery({
    enabled: isProEdition,
  });

  const isNotFound =
    isError && axios.isAxiosError(error) && error.response?.status === 404;
  const isForbidden =
    isError && axios.isAxiosError(error) && error.response?.status === 403;

  const isHandledHttpError = isNotFound || isForbidden;

  const summary = data ?? undefined;
  const requests = summary?.request_logs ?? [];
  const creditsRemaining = summary?.credits_remaining;
  const totalCredits = summary?.credits_total;
  const hasCreditMeter =
    creditsRemaining != null &&
    totalCredits != null &&
    Number.isFinite(creditsRemaining) &&
    Number.isFinite(totalCredits) &&
    totalCredits > 0 &&
    creditsRemaining >= 0 &&
    creditsRemaining <= totalCredits;
  const latestPurchaseDate = React.useMemo(() => {
    const history = summary?.payment_history ?? [];
    const dates = history
      .map((entry) => entry?.paid_at)
      .filter((value): value is string => typeof value === "string" && !!value);
    if (!dates.length) {
      return null;
    }

    return dates.sort((a, b) => b.localeCompare(a))[0];
  }, [summary?.payment_history]);

  const creditStatusDisplayText = React.useMemo(() => {
    const raw = summary?.credit_status;
    if (!raw) {
      return translate("Unknown");
    }
    switch (raw) {
      case "Free trial":
      case "Active":
      case "Low credits":
      case "Out of credits":
        return translate(raw);
      default:
        return raw;
    }
  }, [summary]);

  const showLoading = !isNotFound && !isForbidden && isFetching && !summary;
  const showMain = !isNotFound && !isForbidden && !showLoading && !isError;

  const errorMessage =
    isError && axios.isAxiosError(error) && error.response?.data?.message
      ? error.response.data.message
      : isError && error instanceof Error
        ? error.message
        : null;

  const layoutShell = (body: React.ReactNode): React.ReactElement => (
    <div>
      <Breadcrumb
        id="settings"
        label={translate("Settings")}
        url="."
        external
      />
      <Breadcrumb
        id="solspace-ai"
        label={translate("SolspaceAI")}
        url="settings/ai"
      />
      <SettingsLayout
        activeKey="ai"
        header={
          <HeaderContainer headingClassName="cp-h1">
            {translate("SolspaceAI")}
          </HeaderContainer>
        }
      >
        {body}
      </SettingsLayout>
    </div>
  );

  if (!isProEdition) {
    return layoutShell(
      <AiSettingsEmpty
        title={translate("SolspaceAI requires Freeform Pro")}
        subtitle={translate(
          "Upgrade to the Freeform Pro edition to get access to SolspaceAI.",
        )}
      >
        <a
          href={Craft.getCpUrl("plugin-store/freeform")}
          className="btn submit"
          target="_blank"
          rel="noreferrer"
        >
          {translate("Plugin Store")}
        </a>
      </AiSettingsEmpty>,
    );
  }

  return layoutShell(
    <>
      {isError && !isHandledHttpError && (
        <AiSettingsEmpty
          title={translate("Error loading usage")}
          subtitle={errorMessage ?? translate("Failed to load usage data")}
          iconFade
        />
      )}

      {isNotFound && <AiIntroduction />}

      {isForbidden && (
        <AiSettingsEmpty
          title={translate("Authorize SolspaceAI to view usage")}
          subtitle={translate(
            "Authorize SolspaceAI in the Integrations area (click Authorize on the SolspaceAI integration) to view usage.",
          )}
          iconFade
        >
          <Link to={AI_INTEGRATION_PATH} className="btn submit">
            {translate("Go to Integrations")}
          </Link>
        </AiSettingsEmpty>
      )}

      {showLoading && (
        <DashboardWrapper>
          <CreditSummaryCard>
            <CreditSummaryMain>
              <div>
                <CardLabel>
                  <Skeleton width={106} height={12} />
                </CardLabel>
                <CreditSummaryValue>
                  <Skeleton width={85} height={36} />
                </CreditSummaryValue>
              </div>
              <Skeleton width={122} height={32} />
            </CreditSummaryMain>
          </CreditSummaryCard>

          <Section>
            <SectionTitle>
              <Skeleton width={140} height={12} />
            </SectionTitle>
            <UsageChart>
              <div style={{ height: 260 }} />
            </UsageChart>
          </Section>
        </DashboardWrapper>
      )}

      {showMain && (
        <DashboardWrapper>
          {summary && (
            <CreditSummaryCard>
              <CreditSummaryMain>
                <CreditSummaryBalance>
                  <CreditIcon aria-hidden="true">
                    <img src={solspaceAiIcon} alt="" width={32} height={32} />
                  </CreditIcon>
                  {(creditsRemaining != null || totalCredits != null) && (
                    <div>
                      <CardLabel>{translate("Credits remaining")}</CardLabel>
                      <CreditSummaryValue>
                        {creditsRemaining?.toLocaleString() ?? "—"}
                        {hasCreditMeter && (
                          <small>/ {totalCredits.toLocaleString()}</small>
                        )}
                      </CreditSummaryValue>
                    </div>
                  )}
                </CreditSummaryBalance>
                <CreditSummaryActions>
                  <div>
                    <CreditStatus
                      data-tone={creditStatusTones[summary.credit_status ?? ""]}
                    >
                      {creditStatusDisplayText}
                    </CreditStatus>
                    {summary.credit_status === "Active" &&
                      latestPurchaseDate && (
                        <StatusMeta>
                          {translate("Since")}{" "}
                          {formatAiDate(latestPurchaseDate)}
                        </StatusMeta>
                      )}
                  </div>
                  {React.createElement(
                    "craft-button",
                    {
                      type: "button",
                      variant: "primary",
                      icon: "plus",
                      onClick: () => setShowPlans(true),
                    },
                    translate("Add credits"),
                  )}
                </CreditSummaryActions>
              </CreditSummaryMain>
              {hasCreditMeter && (
                <CreditMeter
                  role="meter"
                  aria-label={translate("Credits remaining")}
                  aria-valuemin={0}
                  aria-valuemax={totalCredits}
                  aria-valuenow={creditsRemaining}
                  data-tone={creditStatusTones[summary.credit_status ?? ""]}
                >
                  <span
                    style={{
                      inlineSize: `${(creditsRemaining / totalCredits) * 100}%`,
                    }}
                  />
                </CreditMeter>
              )}
            </CreditSummaryCard>
          )}

          <React.Suspense fallback={null}>
            <AiUsageChart metrics={summary?.daily_metrics ?? []} />
          </React.Suspense>

          <Section>
            <SectionTitle>{translate("Request Log")}</SectionTitle>
            <SectionDescription>
              {translate(
                "A list of recent AI requests and their credit usage.",
              )}
            </SectionDescription>
            <MetricsTableScroll>
              <MetricsTable>
                <MetricsTableHead>
                  <tr>
                    <MetricsTableHeaderCell>
                      {translate("Date & Time")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Status")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Credits")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Duration")}
                    </MetricsTableHeaderCell>
                    <MetricsTableHeaderCell>
                      {translate("Request ID")}
                    </MetricsTableHeaderCell>
                  </tr>
                </MetricsTableHead>
                <tbody>
                  {requests.length === 0 && (
                    <MetricsTableRow>
                      <MetricsTableEmpty colSpan={5}>
                        {translate("No results found")}
                      </MetricsTableEmpty>
                    </MetricsTableRow>
                  )}
                  {requests.map((log, idx) => (
                    <MetricsTableRow key={log.request_id ?? idx}>
                      <MetricsTableCell>
                        {log.requested_at
                          ? formatAiDateTime(log.requested_at)
                          : log.date
                            ? formatAiDate(log.date)
                            : translate("Unknown")}
                      </MetricsTableCell>
                      <MetricsTableCell>
                        {log.status === "success"
                          ? translate("Success")
                          : log.status === "failure"
                            ? translate("Failed")
                            : log.status || "—"}
                      </MetricsTableCell>
                      <MetricsTableCell>
                        {log.credits != null
                          ? `${log.credits} ${translate("credits")}`
                          : "—"}
                      </MetricsTableCell>
                      <MetricsTableCell>
                        {log.duration_s ?? "—"}
                      </MetricsTableCell>
                      <MetricsTableCell>
                        <code>{log.request_id ?? "—"}</code>
                      </MetricsTableCell>
                    </MetricsTableRow>
                  ))}
                </tbody>
              </MetricsTable>
            </MetricsTableScroll>
          </Section>
        </DashboardWrapper>
      )}
      {showPlans && <AiPlansModal closeModal={closePlans} />}
    </>,
  );
};
