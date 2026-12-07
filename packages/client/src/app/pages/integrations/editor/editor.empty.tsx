import config from "@config/freeform/freeform.config";
import translate from "@ff-client/utils/translations";
import type { FC, KeyboardEvent } from "react";
import { useEffect, useState } from "react";
import { useLocation } from "react-router-dom";

import {
  type Deadline,
  formatIntegrationCountdown,
  getIntegrationDeadline,
  getIntegrationNoticeAnchor,
  integrationLocale,
} from "../integration-deadline";
import { integrationLabel } from "../integration-label";
import {
  useIntegrationFormCounts,
  useIntegrationStatus,
} from "../integration-status.queries";
import { useIntegrationNavigation } from "../sidebar/sidebar.queries";
import { ConnectionChecks } from "./editor.connection-checks";
import {
  StatusDeadlineLink,
  StatusHeader,
  StatusHealthyBanner,
  StatusMetric,
  StatusMetricBanner,
  StatusMetricDetail,
  StatusMetrics,
  StatusPanel,
  StatusSection,
  StatusTabCard,
  StatusTabCards,
} from "./editor.empty.styles";
import { ProviderUpdates } from "./editor.provider-updates";
import { StatusTable } from "./editor.status-table";
import { EditorContainer, EditorWrapper } from "./editor.styles";

const affectedFormsLabel = (count: number | null | undefined) => {
  if (count == null) {
    return undefined;
  }

  return count === 1
    ? translate("1 form affected")
    : translate("{count} forms affected", {
        count: count.toLocaleString(integrationLocale),
      });
};

type StatusCount = {
  label: string;
  icon: string;
  tone?: "error" | "warning";
  value?: number;
  detail?: string;
  pending: boolean;
};

const CountValue: FC<Pick<StatusCount, "value" | "pending">> = ({
  value,
  pending,
}) =>
  value === undefined ? (
    <>
      <span aria-hidden="true">—</span>
      <span className="visually-hidden">
        {translate(pending ? "Loading" : "Unavailable")}
      </span>
    </>
  ) : (
    value.toLocaleString(integrationLocale)
  );

const SummaryCard: FC<{ metric: StatusCount; summary?: string }> = ({
  metric: { label, icon, tone, value, detail, pending },
  summary,
}) => (
  <StatusMetric data-summary={summary} data-tone={value ? tone : undefined}>
    <StatusMetricBanner>
      <i className={`fa-solid ${icon}`} aria-hidden="true" />
      <dl>
        <dt>{label}</dt>
        <dd>
          <CountValue value={value} pending={pending} />
        </dd>
      </dl>
    </StatusMetricBanner>
    {detail && <StatusMetricDetail>{detail}</StatusMetricDetail>}
  </StatusMetric>
);

const moveStatusTab = (event: KeyboardEvent<HTMLDivElement>): void => {
  const key = event.key;
  if (
    ![
      "ArrowLeft",
      "ArrowRight",
      "ArrowUp",
      "ArrowDown",
      "Home",
      "End",
    ].includes(key)
  ) {
    return;
  }

  const tabs = Array.from(
    event.currentTarget.querySelectorAll<HTMLButtonElement>(
      '[role="tab"]:enabled',
    ),
  );
  const index = tabs.indexOf(event.target as HTMLButtonElement);
  if (index < 0) return;

  event.preventDefault();
  const direction = key === "ArrowLeft" || key === "ArrowUp" ? -1 : 1;
  const target =
    tabs[
      key === "Home"
        ? 0
        : key === "End"
          ? tabs.length - 1
          : (index + direction + tabs.length) % tabs.length
    ];
  target?.focus();
  target?.click();
};

type AffectedFormGroup = "attention" | "upcoming";

export const IntegrationsEmptyView: FC = () => {
  const { key: locationKey, search } = useLocation();
  const [selection, setSelection] = useState<{
    group: AffectedFormGroup;
    locationKey: string;
  }>();
  const notices = useIntegrationStatus();
  const navigation = useIntegrationNavigation();
  const canManage = config.permissions.integrations === "manage";
  const instances = (navigation.data ?? []).flatMap(({ entries }) =>
    entries.flatMap(({ instances, type }) => {
      if (
        type.editions.length &&
        !type.editions.includes(config.editions.edition)
      ) {
        return [];
      }

      return instances.map((instance) => ({
        ...instance,
        name: integrationLabel(instance.name || type.name, type.shortName),
        path: `/integrations/${type.type}/${type.shortName}/${instance.id}`,
        iconSvg: type.iconSvg,
      }));
    }),
  );
  const iconsById = new Map(
    instances.map(({ id, iconSvg }) => [String(id), iconSvg]),
  );
  const connectionErrors = instances.filter(
    ({ hasConnectionError }) => hasConnectionError,
  );
  const errors = canManage ? connectionErrors : [];
  const awaitingChecks = instances.filter(
    ({ connectionCheckStatus }) => connectionCheckStatus === "awaiting",
  );
  const savedNotices = notices.data?.saved ?? [];
  const needsAttention = savedNotices.filter(
    ({ status }) => status === "retired" || status === "unavailable",
  );
  const upcoming = savedNotices.filter(
    ({ status }) => status === "retiring" || status === "upgrade",
  );
  const hasAttention = errors.length > 0 || needsAttention.length > 0;
  const isPending = notices.isPending || (canManage && navigation.isPending);
  const isError = notices.isError || (canManage && navigation.isError);
  const statusKnown = !isPending && !isError;
  const showHealthyBanner =
    statusKnown &&
    navigation.isSuccess &&
    instances.some(
      ({ connectionCheckStatus }) => connectionCheckStatus === "authorized",
    ) &&
    !hasAttention &&
    !upcoming.length &&
    !connectionErrors.length &&
    !awaitingChecks.length;
  const attentionIds = new Set(
    [...errors, ...needsAttention].map(({ id }) => Number(id)),
  );
  const upcomingIds = new Set(upcoming.map(({ id }) => id));
  const formGroups = {
    configured:
      navigation.isSuccess && !isPending
        ? instances.map(({ id }) => Number(id)).sort((a, b) => a - b)
        : [],
    attention: statusKnown ? [...attentionIds].sort((a, b) => a - b) : [],
    upcoming: statusKnown ? [...upcomingIds].sort((a, b) => a - b) : [],
  };
  const { data: formCounts } = useIntegrationFormCounts(formGroups);
  const availableGroups: AffectedFormGroup[] = [];
  if (!isPending) {
    if (hasAttention) availableGroups.push("attention");
    if (upcoming.length) availableGroups.push("upcoming");
  }
  const selectedGroup =
    selection?.locationKey === locationKey ? selection.group : undefined;
  const searchParams = new URLSearchParams(search);
  const noticeAnchor = searchParams.get("notice");
  const noticeTarget =
    !selectedGroup &&
    noticeAnchor &&
    upcoming.some(
      ({ id, status, date }) =>
        date &&
        (status === "retiring" || status === "upgrade") &&
        getIntegrationNoticeAnchor(id, status, date) === noticeAnchor,
    )
      ? noticeAnchor
      : undefined;
  const preferredGroup =
    selectedGroup ?? (noticeTarget ? "upcoming" : undefined);
  const activeGroup =
    preferredGroup && availableGroups.includes(preferredGroup)
      ? preferredGroup
      : availableGroups[0];

  // biome-ignore lint/correctness/useExhaustiveDependencies: Reopening the same link must refocus its notice.
  useEffect(() => {
    if (!noticeTarget || activeGroup !== "upcoming") return;

    const target = document.getElementById(noticeTarget);
    target?.focus({ preventScroll: true });
    target?.scrollIntoView({ block: "nearest", inline: "nearest" });
  }, [activeGroup, locationKey, noticeTarget]);

  const configuredFormCount = instances.length ? formCounts?.configured : 0;
  const today = new Date();
  let nextDeadline:
    | (Deadline & { provider: string; anchor: string })
    | undefined;

  for (const { id, date, provider, status } of upcoming) {
    if (status !== "retiring" && status !== "upgrade") continue;

    const deadline = getIntegrationDeadline(date, today);
    if (
      deadline &&
      deadline.daysLeft >= 0 &&
      (!nextDeadline || deadline.daysLeft < nextDeadline.daysLeft)
    ) {
      nextDeadline = {
        ...deadline,
        provider,
        anchor: getIntegrationNoticeAnchor(id, status, deadline.date),
      };
    }
  }

  if (nextDeadline) searchParams.set("notice", nextDeadline.anchor);
  const [beforeCountdown, afterCountdown] = nextDeadline
    ? translate("Next deadline: {provider} {countdown}", {
        provider: nextDeadline.provider,
        countdown: "{countdown}",
      }).split("{countdown}")
    : [];

  const configured: StatusCount = {
    label: translate(
      navigation.isSuccess && instances.length === 1
        ? "Configured integration"
        : "Configured integrations",
    ),
    icon: "fa-plug",
    value: navigation.isSuccess ? instances.length : undefined,
    detail:
      !navigation.isSuccess || configuredFormCount == null
        ? undefined
        : translate(
            configuredFormCount === 1
              ? "Used by 1 form"
              : "Used by {count} forms",
            { count: configuredFormCount.toLocaleString(integrationLocale) },
          ),
    pending: navigation.isPending,
  };
  const metrics: Array<StatusCount & { group: AffectedFormGroup }> = [
    {
      label: translate(
        statusKnown && attentionIds.size !== 1
          ? "Need attention"
          : "Needs attention",
      ),
      icon: "fa-circle-exclamation",
      tone: "error",
      value: statusKnown ? attentionIds.size : undefined,
      detail: statusKnown
        ? affectedFormsLabel(attentionIds.size ? formCounts?.attention : 0)
        : undefined,
      group: "attention",
      pending: isPending,
    },
    {
      label: translate(
        notices.isSuccess && upcomingIds.size === 1
          ? "Upcoming change"
          : "Upcoming changes",
      ),
      icon: "fa-triangle-exclamation",
      tone: "warning",
      value: notices.isSuccess ? upcomingIds.size : undefined,
      detail: statusKnown
        ? affectedFormsLabel(upcomingIds.size ? formCounts?.upcoming : 0)
        : undefined,
      group: "upcoming",
      pending: notices.isPending,
    },
  ];

  return (
    <EditorContainer>
      <EditorWrapper>
        <StatusPanel aria-labelledby="integration-status-heading">
          <StatusHeader>
            <h2 id="integration-status-heading">
              {translate("Integration Status")}
            </h2>
            {nextDeadline && (
              <StatusDeadlineLink
                to={{ search: searchParams.toString() }}
                data-tone={nextDeadline.tone}
              >
                <i className="fa-solid fa-clock" aria-hidden="true" />
                <span>
                  {beforeCountdown}
                  <time
                    dateTime={nextDeadline.date}
                    title={nextDeadline.formattedDate}
                  >
                    {formatIntegrationCountdown(nextDeadline.daysLeft)}
                  </time>
                  {afterCountdown}
                </span>
              </StatusDeadlineLink>
            )}
          </StatusHeader>
          <StatusMetrics data-has-tabs={activeGroup ? "" : undefined}>
            <SummaryCard metric={configured} summary="configured" />
            <StatusTabCards
              role={activeGroup ? "tablist" : undefined}
              aria-labelledby={
                activeGroup ? "integration-status-heading" : undefined
              }
              onKeyDown={activeGroup ? moveStatusTab : undefined}
            >
              {metrics.map((metric) => {
                const { group, value, tone, icon, label, pending, detail } =
                  metric;
                if (!activeGroup)
                  return <SummaryCard key={group} metric={metric} />;

                const enabled = availableGroups.includes(group);
                const selected = activeGroup === group;
                return (
                  <StatusTabCard
                    key={group}
                    id={`integration-status-tab-${group}`}
                    data-tone={enabled ? tone : undefined}
                    aria-controls={
                      enabled ? `integration-status-panel-${group}` : undefined
                    }
                    aria-selected={selected}
                    tabIndex={selected ? 0 : -1}
                    disabled={!enabled}
                    onClick={() => setSelection({ group, locationKey })}
                  >
                    <StatusMetricBanner as="span">
                      <i className={`fa-solid ${icon}`} aria-hidden="true" />
                      <span className="ff-status-tab-copy">
                        <span className="ff-status-tab-value">
                          <CountValue value={value} pending={pending} />
                        </span>
                        <span className="ff-status-tab-label">{label}</span>
                      </span>
                    </StatusMetricBanner>
                    {detail && (
                      <StatusMetricDetail>{detail}</StatusMetricDetail>
                    )}
                  </StatusTabCard>
                );
              })}
            </StatusTabCards>
          </StatusMetrics>
          {showHealthyBanner && (
            <StatusHealthyBanner role="status">
              <i className="fa-solid fa-circle-check" aria-hidden="true" />
              <span>
                {translate(
                  "Freeform hasn’t flagged any issues or upcoming changes for this installation’s integrations.",
                )}
              </span>
            </StatusHealthyBanner>
          )}
          {availableGroups.map((group) => {
            const isAttention = group === "attention";

            return (
              <StatusSection
                key={group}
                $status={isAttention ? "error" : "warning"}
                id={`integration-status-panel-${group}`}
                role="tabpanel"
                aria-labelledby={`integration-status-tab-${group}`}
                hidden={group !== activeGroup}
              >
                {group === activeGroup && (
                  <StatusTable
                    integrationIds={formGroups[group]}
                    entries={[
                      ...(isAttention
                        ? errors.map(
                            ({
                              id,
                              name,
                              iconSvg,
                              path,
                              connectionErrorSummary,
                              connectionErrorSince,
                            }) => ({
                              id: Number(id),
                              name,
                              iconSvg,
                              path,
                              connectionError: true,
                              connectionErrorSince,
                              message: translate(connectionErrorSummary),
                            }),
                          )
                        : []),
                      ...(isAttention ? needsAttention : upcoming).map(
                        (notice) => ({
                          ...notice,
                          name: notice.name || notice.provider,
                          iconSvg: iconsById.get(String(notice.id)),
                          path: `/${notice.path}`,
                        }),
                      ),
                    ]}
                  />
                )}
              </StatusSection>
            );
          })}
          <ConnectionChecks
            connections={awaitingChecks}
            canManage={canManage}
          />
          {isPending && (
            <p role="status">{translate("Loading integration status…")}</p>
          )}
          {isError && (
            <p role="status">
              {translate("Could not load all integration status information.")}
            </p>
          )}
        </StatusPanel>
        <ProviderUpdates />
      </EditorWrapper>
    </EditorContainer>
  );
};
