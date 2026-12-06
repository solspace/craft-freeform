import config from "@config/freeform/freeform.config";
import translate from "@ff-client/utils/translations";
import ExclamationIcon from "@ff-icons/actions/exclamation";
import DOMPurify from "dompurify";
import type { FC, PropsWithChildren } from "react";
import { useState } from "react";
import { Link } from "react-router-dom";

import {
  type Deadline,
  getIntegrationDeadline,
  integrationLocale,
} from "../integration-deadline";
import { integrationLabel } from "../integration-label";
import {
  useIntegrationFormCounts,
  useIntegrationStatus,
} from "../integration-status.queries";
import { useIntegrationNavigation } from "../sidebar/sidebar.queries";
import { type AffectedFormGroup, AffectedForms } from "./editor.affected-forms";
import {
  AffectedFormsToggle,
  StatusActions,
  StatusDeadlineMetric,
  StatusList,
  StatusMessage,
  StatusMetric,
  StatusMetrics,
  StatusPanel,
  StatusRow,
  StatusSection,
  StatusTitle,
} from "./editor.empty.styles";
import { ProviderUpdates } from "./editor.provider-updates";
import { EditorContainer, EditorWrapper } from "./editor.styles";
import { useConnectionErrors } from "./titlebar/titlebar.queries";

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

const StatusIcon: FC<{ status: "error" | "warning" }> = ({ status }) =>
  status === "error" ? (
    <i className="fa-solid fa-circle-exclamation" aria-hidden="true" />
  ) : (
    <ExclamationIcon aria-hidden="true" />
  );

type StatusItemProps = PropsWithChildren<{
  name: string;
  iconSvg?: string;
  message: string;
  path: string;
}>;

const StatusItem: FC<StatusItemProps> = ({
  name,
  iconSvg,
  message,
  path,
  children,
}) => (
  <StatusRow>
    <StatusTitle>
      {iconSvg && (
        <span
          aria-hidden="true"
          dangerouslySetInnerHTML={{ __html: DOMPurify.sanitize(iconSvg) }}
        />
      )}
      {name}
    </StatusTitle>
    <StatusMessage>{message}</StatusMessage>
    <StatusActions>
      <Link
        aria-label={translate("Review {integration}", { integration: name })}
        className="btn small"
        to={path}
      >
        {translate("Review")}
      </Link>
      {children}
    </StatusActions>
  </StatusRow>
);

const ProviderNoticeLink: FC<{ source: string }> = ({ source }) => (
  <a
    aria-label={translate("Provider notice")}
    className="btn small"
    href={source}
    target="_blank"
    rel="noreferrer"
  >
    <span>{translate("Notice")}</span>
    <i className="fa-solid fa-up-right-from-square" aria-hidden="true" />
  </a>
);

export const IntegrationsEmptyView: FC = () => {
  const [expandedGroup, setExpandedGroup] = useState<AffectedFormGroup | null>(
    null,
  );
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
  const errors = useConnectionErrors(
    canManage ? instances : [],
    navigation.dataUpdatedAt,
  );
  const savedNotices = notices.data?.saved ?? [];
  const needsAttention = savedNotices.filter(
    ({ status }) => status === "retired" || status === "unavailable",
  );
  const upcoming = savedNotices.filter(
    ({ status }) => status === "retiring" || status === "upgrade",
  );
  const hasAttention = errors.length > 0 || needsAttention.length > 0;
  const hasItems = hasAttention || upcoming.length > 0;
  const isPending = notices.isPending || (canManage && navigation.isPending);
  const isError = notices.isError || (canManage && navigation.isError);
  const statusKnown = !isPending && !isError;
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
  const openGroup =
    expandedGroup && formGroups[expandedGroup].length ? expandedGroup : null;
  const configuredFormCount = instances.length ? formCounts?.configured : 0;
  const today = new Date();
  let nextDeadline: (Deadline & { provider: string }) | undefined;

  for (const { date, provider } of upcoming) {
    const deadline = getIntegrationDeadline(date, today);
    if (
      deadline &&
      deadline.daysLeft >= 0 &&
      (!nextDeadline || deadline.daysLeft < nextDeadline.daysLeft)
    ) {
      nextDeadline = { ...deadline, provider };
    }
  }

  let deadlineTone: "error" | "warning" | undefined;
  let deadlineLabel = notices.isPending
    ? translate("Loading…")
    : translate("Unavailable");
  if (notices.isSuccess) {
    deadlineLabel = translate("None scheduled");
    if (nextDeadline) {
      const { daysLeft, tone } = nextDeadline;
      deadlineTone = tone;
      if (daysLeft === 0) {
        deadlineLabel = translate("Today");
      } else if (daysLeft === 1) {
        deadlineLabel = translate("1 day left");
      } else {
        deadlineLabel = translate("{days} days left", {
          days: daysLeft.toLocaleString(integrationLocale),
        });
      }
    }
  }

  const metrics = [
    {
      label: translate("Configured integrations"),
      icon: "fa-plug",
      tone: "configured",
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
    },
    {
      label: translate("Needs attention"),
      icon: "fa-circle-exclamation",
      tone: "error",
      value: statusKnown ? attentionIds.size : undefined,
      detail: statusKnown
        ? affectedFormsLabel(attentionIds.size ? formCounts?.attention : 0)
        : undefined,
      formGroup: formCounts?.attention ? ("attention" as const) : undefined,
      pending: isPending,
    },
    {
      label: translate("Upcoming changes"),
      icon: "fa-triangle-exclamation",
      tone: "warning",
      value: notices.isSuccess ? upcomingIds.size : undefined,
      detail: statusKnown
        ? affectedFormsLabel(upcomingIds.size ? formCounts?.upcoming : 0)
        : undefined,
      formGroup: formCounts?.upcoming ? ("upcoming" as const) : undefined,
      pending: notices.isPending,
    },
  ];

  return (
    <EditorContainer>
      <EditorWrapper>
        <StatusPanel aria-labelledby="integration-status-heading">
          <h2 id="integration-status-heading">
            {translate("Integration Status")}
          </h2>
          <StatusMetrics>
            {metrics.map(
              ({ label, icon, tone, value, detail, formGroup, pending }) => (
                <StatusMetric
                  key={icon}
                  data-tone={
                    value !== undefined && value > 0 ? tone : undefined
                  }
                >
                  <i className={`fa-solid ${icon}`} aria-hidden="true" />
                  <dt>{label}</dt>
                  <dd>
                    {value === undefined ? (
                      <>
                        <span aria-hidden="true">—</span>
                        <span className="visually-hidden">
                          {pending
                            ? translate("Loading")
                            : translate("Unavailable")}
                        </span>
                      </>
                    ) : (
                      <>
                        {value.toLocaleString(integrationLocale)}
                        {detail && (
                          <small>
                            {formGroup ? (
                              <AffectedFormsToggle
                                type="button"
                                aria-expanded={openGroup === formGroup}
                                aria-controls={
                                  openGroup === formGroup
                                    ? "integration-affected-forms"
                                    : undefined
                                }
                                onClick={() =>
                                  setExpandedGroup(
                                    openGroup === formGroup ? null : formGroup,
                                  )
                                }
                              >
                                <span>{detail}</span>
                                <i
                                  className={`fa-solid ${openGroup === formGroup ? "fa-chevron-up" : "fa-chevron-down"}`}
                                  aria-hidden="true"
                                />
                              </AffectedFormsToggle>
                            ) : (
                              detail
                            )}
                          </small>
                        )}
                      </>
                    )}
                  </dd>
                </StatusMetric>
              ),
            )}
            <StatusDeadlineMetric data-tone={deadlineTone}>
              <i className="fa-solid fa-calendar-day" aria-hidden="true" />
              <dt>{translate("Next deadline")}</dt>
              <dd>
                {deadlineLabel}
                {notices.isSuccess && nextDeadline && (
                  <small>
                    <time dateTime={nextDeadline.date}>
                      {translate("{provider} on {date}", {
                        provider: nextDeadline.provider,
                        date: nextDeadline.formattedDate,
                      })}
                    </time>
                  </small>
                )}
              </dd>
            </StatusDeadlineMetric>
          </StatusMetrics>
          {openGroup && (
            <AffectedForms
              group={openGroup}
              integrationIds={formGroups[openGroup]}
              iconsById={iconsById}
              integrations={
                openGroup === "attention"
                  ? [
                      ...errors.map(({ id, name }) => ({
                        id: Number(id),
                        name,
                      })),
                      ...needsAttention,
                    ]
                  : upcoming
              }
            />
          )}
          {isPending && (
            <p role="status">{translate("Loading integration status…")}</p>
          )}
          {isError && (
            <p role="status">
              {translate("Could not load all integration status information.")}
            </p>
          )}
          {statusKnown && !hasItems && (
            <p className="ff-integration-all-clear" role="status">
              <i className="fa-solid fa-circle-check" aria-hidden="true" />
              <span>{translate("There are no known integration issues.")}</span>
            </p>
          )}
          {hasAttention && (
            <StatusSection
              $status="error"
              aria-labelledby="integration-attention-heading"
            >
              <h3 id="integration-attention-heading">
                <StatusIcon status="error" />
                <span>{translate("Needs attention")}</span>
              </h3>
              <StatusList>
                {errors.map((error) => (
                  <StatusItem
                    key={`error-${error.id}`}
                    name={error.name}
                    iconSvg={error.iconSvg}
                    message={
                      error.connectionErrorSummary
                        ? translate("Connection error. {error}", {
                            error: translate(error.connectionErrorSummary),
                          })
                        : translate("Connection error")
                    }
                    path={error.path}
                  />
                ))}
                {needsAttention.map((notice) => (
                  <StatusItem
                    key={notice.id}
                    name={notice.name || notice.provider}
                    iconSvg={iconsById.get(String(notice.id))}
                    message={notice.message}
                    path={`/${notice.path}`}
                  >
                    {notice.source && (
                      <ProviderNoticeLink source={notice.source} />
                    )}
                  </StatusItem>
                ))}
              </StatusList>
            </StatusSection>
          )}
          {upcoming.length > 0 && (
            <StatusSection
              $status="warning"
              aria-labelledby="integration-upcoming-heading"
            >
              <h3 id="integration-upcoming-heading">
                <StatusIcon status="warning" />
                <span>{translate("Upcoming changes")}</span>
              </h3>
              <StatusList>
                {upcoming.map((notice) => (
                  <StatusItem
                    key={notice.id}
                    name={notice.name || notice.provider}
                    iconSvg={iconsById.get(String(notice.id))}
                    message={notice.message}
                    path={`/${notice.path}`}
                  >
                    {notice.source && (
                      <ProviderNoticeLink source={notice.source} />
                    )}
                  </StatusItem>
                ))}
              </StatusList>
            </StatusSection>
          )}
        </StatusPanel>
        <ProviderUpdates />
      </EditorWrapper>
    </EditorContainer>
  );
};
