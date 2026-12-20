import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import config from "@config/freeform/freeform.config";
import { useConfirmLeaveBuilder } from "@editor/builder/tabs/modals/confirm-submissions.modal";
import { useAppSelector } from "@editor/store";
import { useSiteContext } from "@ff-client/contexts/site/site.context";
import { useFetchFieldTypes } from "@ff-client/queries/field-types";
import type {
  FormStatsDays,
  useQueryFormStats,
  useQueryFormUsage,
} from "@ff-client/queries/forms";
import type { useQueryNotificationTypes } from "@ff-client/queries/notifications";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import { generateUrl } from "@ff-client/utils/urls";
import { useEffect, useMemo, useState } from "react";
import { useResolvedPath } from "react-router-dom";
import { FormSettingsContainer, SectionHeader } from "./settings.editor.styles";
import {
  activityPeriodLabel,
  SubmissionActivityChart,
} from "./settings.usage.chart";
import {
  compactMetricValue,
  UsageMetricValue,
} from "./settings.usage.metric-value";
import { useMetricRulesLayout } from "./settings.usage.metrics-layout";
import {
  ConfigurationStatusChips,
  UsageStatusIndicator,
} from "./settings.usage.status-chips";
import {
  DiagnosticsGrid,
  Metrics,
  UsageContent,
  UsageHeader,
  UsagePanel,
} from "./settings.usage.styles";

const submitBehaviorLabels: Record<string, string> = {
  reload: "Reload form with banner",
  "redirect-return-url": "Redirect to another URL",
  "load-success-template": "Replace with success message",
  "redirect-entry": "Redirect to an entry",
};

type UsageProps = {
  chartDays: FormStatsDays;
  setChartDays: (days: FormStatsDays) => void;
  stats: ReturnType<typeof useQueryFormStats>;
  usage: ReturnType<typeof useQueryFormUsage>;
  notificationTypes: ReturnType<typeof useQueryNotificationTypes>["data"];
};

export const FormUsage = ({
  chartDays,
  setChartDays,
  stats,
  usage,
  notificationTypes,
}: UsageProps) => {
  const form = useAppSelector((state) => state.form);
  const fields = useAppSelector((state) => state.layout.fields);
  const pages = useAppSelector((state) => state.layout.pages);
  const notifications = useAppSelector((state) => state.notifications.items);
  const integrations = useAppSelector((state) => state.integrations);
  const enabledRuleCount = useAppSelector(
    ({ rules }) =>
      [
        ...rules.fields.items,
        ...rules.pages.items,
        ...rules.buttons.items,
        ...rules.notifications.items,
        ...rules.integrations.items,
        ...(rules.submitForm.item ? [rules.submitForm.item] : []),
      ].filter((rule) => rule.enabled).length,
  );
  const { current } = useSiteContext();
  const confirmLeaveBuilder = useConfirmLeaveBuilder();
  const { data: fieldTypes } = useFetchFieldTypes();
  const [showAllElements, setShowAllElements] = useState(false);
  const elements = usage.data?.pages.flatMap((page) => page.items) ?? [];
  const elementTotal = usage.data?.pages[0]?.total ?? 0;
  const visibleElements = showAllElements ? elements : elements.slice(0, 5);
  const enabledSiteIds = new Set(
    (
      form.settings.general?.sites ?? config.sites.list.map((site) => site.id)
    ).map(String),
  );
  const sites = config.sites.list
    .map((site) => ({ ...site, enabled: enabledSiteIds.has(String(site.id)) }))
    .sort((a, b) => Number(b.enabled) - Number(a.enabled));
  const showSites = config.sites.enabled && sites.length > 1;
  const currentPath = useResolvedPath("");
  const submissionListUrl = (folder: "submissions" | "spam") =>
    form.id && form.canManageSubmissions
      ? generateUrl(
          `${folder}?${new URLSearchParams({
            source: `form:${form.id}`,
            ...(current?.handle ? { site: current.handle } : {}),
          })}`,
        )
      : undefined;
  const submissionsUrl = submissionListUrl("submissions");
  const spamReviewUrl = stats.data?.spamStored
    ? submissionListUrl("spam")
    : undefined;
  const [copyStatus, setCopyStatus] = useState<"copied" | "failed" | null>(
    null,
  );
  useEffect(() => {
    if (!copyStatus) return;
    const timeout = window.setTimeout(() => setCopyStatus(null), 3000);
    return () => window.clearTimeout(timeout);
  }, [copyStatus]);

  const types = Object.entries(
    fields.reduce<Record<string, number>>((counts, field) => {
      const name =
        fieldTypes?.find((type) => type.typeClass === field.typeClass)?.name ??
        field.typeClass.split("\\").pop();
      counts[name] = (counts[name] ?? 0) + 1;
      return counts;
    }, {}),
  ).sort(([a], [b]) => a.localeCompare(b));
  const notificationTypeName = (className: string) => {
    if (!notificationTypes) return undefined;
    const type = notificationTypes.find((item) => item.className === className);
    return translate(type?.name ?? "Unknown");
  };
  const enabledNotifications = notifications.filter((item) => item.enabled);
  const enabledIntegrations = integrations.filter((item) => item.enabled);
  const disabledIntegrations = integrations.filter((item) => !item.enabled);
  const enabled = (value: unknown) =>
    translate(
      value === true ? "Enabled" : value === false ? "Disabled" : "Unknown",
    );
  const storage: unknown = form.settings.general?.storeData;
  const ajax: unknown = form.settings.behavior?.ajax;
  const submitBehavior = form.settings.behavior?.successBehavior;
  const spamDescription =
    stats.data?.spamStored === false ? "Blocked attempts" : "Currently stored";
  const submissionsCount = stats.isError
    ? undefined
    : stats.data?.totals.submissions;
  const spamCount = stats.isError ? undefined : stats.data?.totals.spam;
  const priorityMetrics = useMemo(
    () => [
      {
        value: compactMetricValue(submissionsCount),
        label: translate("Submissions"),
        note: translate(submissionsUrl ? "View submissions" : "All time"),
      },
      {
        value: compactMetricValue(spamCount),
        label: translate("Spam"),
        note: translate(spamReviewUrl ? "Review spam" : spamDescription),
      },
    ],
    [
      submissionsCount,
      spamCount,
      submissionsUrl,
      spamReviewUrl,
      spamDescription,
    ],
  );
  const { ref: metricsRef, hideRules } = useMetricRulesLayout(priorityMetrics);
  const count = (value?: number) =>
    value === undefined ? "—" : value.toLocaleString();
  const recent = stats.data?.daily.reduce(
    (totals, day) => ({
      submissions: totals.submissions + day.submissions,
      spam: totals.spam + day.spam,
    }),
    { submissions: 0, spam: 0 },
  );
  const details: Array<
    [label: string, value: string | number, status?: boolean]
  > = [
    [translate("Form ID"), form.id ?? translate("Unsaved")],
    [translate("Handle"), form.handle],
    [
      translate("Freeform"),
      `${config.metadata.freeform.version} (${config.editions.edition})`,
    ],
    [translate("Craft CMS"), config.metadata.craft.version],
    [translate("PHP"), stats.data?.phpVersion ?? "—"],
    [
      translate("Store submitted data"),
      enabled(storage),
      typeof storage === "boolean" ? storage : undefined,
    ],
    [
      translate("AJAX submissions"),
      enabled(ajax),
      typeof ajax === "boolean" ? ajax : undefined,
    ],
    [
      translate("Submit behavior"),
      translate(submitBehaviorLabels[submitBehavior] ?? "Unknown"),
    ],
    ...(submitBehavior === "redirect-return-url"
      ? [
          [
            translate("Return URL"),
            form.settings.behavior?.returnUrl || "—",
          ] as [string, string],
        ]
      : []),
    [
      translate("Last submission"),
      stats.isError || !stats.data
        ? "—"
        : stats.data.lastSubmissionAt
          ? new Date(stats.data.lastSubmissionAt).toLocaleString(undefined, {
              timeZoneName: "short",
            })
          : translate("No submissions yet."),
    ],
  ];
  const copyDiagnostics = async () => {
    const report = [
      `${translate("Usage & Stats")} — ${form.name}`,
      ...details.map(([label, value]) => `${label}: ${value}`),
      `${translate("Fields")}: ${fields.length} (${types.map(([name, total]) => `${translate(name)}: ${total}`).join(", ")})`,
      ...(showSites
        ? [
            `${translate("Sites")}: ${sites.map((site) => `${site.name} (${site.id}): ${enabled(site.enabled)}`).join(", ")}`,
          ]
        : []),
      `${translate("Pages")}: ${pages.length}`,
      `${translate("Rules")}: ${enabledRuleCount} ${translate("enabled")}`,
      `${translate("Notifications")}: ${enabledNotifications.length}/${notifications.length} ${translate("enabled")}`,
      ...notifications.map(
        (item) => `  ${item.name}: ${enabled(item.enabled)}`,
      ),
      `${translate("Active integrations")}: ${enabledIntegrations.map((item) => item.name).join(", ") || translate("None")}`,
      `${translate("Disabled integrations")}: ${disabledIntegrations.map((item) => item.name).join(", ") || translate("None")}`,
      `${translate("Submissions")}: ${count(stats.data?.totals.submissions)}`,
      `${translate("Spam")} (${translate(spamDescription)}): ${count(stats.data?.totals.spam)}`,
      `${activityPeriodLabel(stats.data?.days ?? chartDays)} (UTC): ${translate("Submissions")}: ${count(recent?.submissions)}, ${translate("Stored spam")}: ${count(recent?.spam)}`,
      `${translate("Usage in Elements")}: ${count(elementTotal)}`,
      ...(elementTotal > elements.length
        ? [
            translate("Showing {count} of {total}", {
              count: elements.length,
              total: elementTotal,
            }),
          ]
        : []),
      ...elements.map(
        (item) => `${item.title} (${item.type}, ${translate(item.status)})`,
      ),
      `${translate("Snapshot")}: ${stats.data?.generatedAt ?? "—"}`,
      translate(
        "Reflects current builder settings and may include unsaved changes.",
      ),
      ...(stats.data?.spamStored === false
        ? [
            translate(
              "Spam storage is disabled. The chart only includes stored spam. Discarded spam has no daily history.",
            ),
          ]
        : []),
    ].join("\n");
    try {
      await navigator.clipboard.writeText(report);
      setCopyStatus("copied");
    } catch {
      setCopyStatus("failed");
    }
  };

  return (
    <FormSettingsContainer>
      <Breadcrumb
        id="settings-usage"
        label={translate("Usage & Stats")}
        url={currentPath.pathname}
      />
      <UsageContent>
        <UsageHeader>
          <div>
            <SectionHeader>{translate("Usage & Stats")}</SectionHeader>
            <p className="muted">
              {translate(
                "Form activity, configuration, and element usage at a glance.",
              )}
            </p>
          </div>
          <div className="copy-action">
            <button
              type="button"
              className="btn"
              onClick={copyDiagnostics}
              disabled={!form.id || stats.isPending || usage.isPending}
            >
              <i
                className={
                  copyStatus === "copied"
                    ? "fa-light fa-check"
                    : "fa-light fa-copy"
                }
                aria-hidden="true"
              />
              {translate(
                copyStatus === "copied" ? "Copied" : "Copy diagnostics",
              )}
            </button>
            <span role="status" aria-live="polite" className="muted">
              {copyStatus === "failed"
                ? translate(
                    "Could not copy. Take a screenshot of this page instead.",
                  )
                : null}
            </span>
          </div>
        </UsageHeader>

        {!form.id && (
          <p className="muted">
            {translate(
              "Save this form to view submission statistics and element usage.",
            )}
          </p>
        )}
        {stats.isError && (
          <p className="error" role="alert">
            {translate("Could not load submission statistics.")}{" "}
            <button
              type="button"
              className="btn small"
              onClick={() => stats.refetch()}
            >
              {translate("Retry")}
            </button>
          </p>
        )}

        <Metrics
          ref={metricsRef}
          data-rules-hidden={hideRules}
          aria-label={translate("Form totals")}
        >
          {[
            {
              label: "Submissions",
              value: submissionsCount,
              note: translate("All time"),
              reviewUrl: submissionsUrl,
              reviewLabel: "View submissions",
              icon: "fa-inbox",
              tone: "blue",
            },
            {
              label: "Spam",
              value: spamCount,
              note: translate(spamDescription),
              reviewUrl: spamReviewUrl,
              reviewLabel: "Review spam",
              icon: "fa-shield-halved",
              tone: "amber",
            },
            {
              label: "Fields",
              value: fields.length,
              note: translate("Types: {types}", {
                types: types.length,
              }),
              icon: "fa-input-text",
              tone: "violet",
            },
            {
              label: "Rules",
              value: enabledRuleCount,
              note: translate("Enabled"),
              icon: "fa-code-branch",
              tone: "slate",
            },
            {
              label: "Notifications",
              value: notifications.length,
              note: translate("{count} enabled", {
                count: enabledNotifications.length,
              }),
              icon: "fa-envelope",
              tone: "teal",
            },
            {
              label: "Integrations",
              value: enabledIntegrations.length,
              note: translate("Enabled"),
              icon: "fa-plug",
              tone: "rose",
            },
          ].map((metric) => (
            <div
              className="metric-card"
              data-tone={metric.tone}
              data-priority={
                metric.label === "Submissions" || metric.label === "Spam"
              }
              data-metric={metric.label.toLowerCase()}
              hidden={metric.label === "Rules" && hideRules}
              key={metric.label}
            >
              <UsageMetricValue value={metric.value} />
              <div className="metric-details">
                <span className="metric-label">{translate(metric.label)}</span>
                <p className="muted">
                  {metric.reviewUrl ? (
                    <a
                      className="metric-review"
                      href={metric.reviewUrl}
                      onClick={(event) => {
                        event.preventDefault();
                        confirmLeaveBuilder(metric.reviewUrl);
                      }}
                    >
                      {translate(metric.reviewLabel)}
                    </a>
                  ) : (
                    metric.note
                  )}
                </p>
              </div>
              <span className="metric-icon" aria-hidden="true">
                <i className={`fa-light ${metric.icon}`} />
              </span>
            </div>
          ))}
        </Metrics>

        <UsagePanel aria-labelledby="submission-activity-title">
          {stats.data && !stats.isError ? (
            <>
              <SubmissionActivityChart
                daily={stats.data.daily}
                days={chartDays}
                onDaysChange={setChartDays}
                loading={stats.isFetching}
              />
              <p className="muted chart-footnote">
                {translate(
                  "Counts reflect currently stored data. Drafts and deleted submissions are excluded.",
                )}
              </p>
              {!stats.data.spamStored && (
                <p className="muted">
                  {translate(
                    "Spam storage is disabled. The chart only includes stored spam. Discarded spam has no daily history.",
                  )}
                </p>
              )}
            </>
          ) : (
            <>
              <div className="section-heading">
                <div>
                  <h2 id="submission-activity-title">
                    {translate("Submission activity")}
                  </h2>
                  <p className="muted">{translate("Last 90 days (UTC)")}</p>
                </div>
              </div>
              <p className="muted" role="status">
                {translate(
                  stats.isError
                    ? "Statistics unavailable."
                    : form.id
                      ? "Loading statistics…"
                      : "Statistics will appear after saving.",
                )}
              </p>
            </>
          )}
        </UsagePanel>

        <UsagePanel
          className="usage-elements-panel"
          data-empty={!!usage.data && elementTotal === 0}
          aria-labelledby="usage-elements-title"
        >
          <div className="section-heading">
            <div className="heading-label">
              <h2 id="usage-elements-title">
                {translate("Usage in Elements")}
              </h2>
              {usage.data && (
                <span className="count">{elementTotal.toLocaleString()}</span>
              )}
            </div>
            {usage.data && elementTotal === 0 && (
              <p className="muted usage-empty">
                {translate(
                  "This form is currently not attached to any elements.",
                )}
              </p>
            )}
          </div>
          {usage.isPending && form.id && (
            <p className="muted" role="status">
              {translate("Loading element usage…")}
            </p>
          )}
          {usage.isError && (
            <p className="error" role="alert">
              {translate("Could not load element usage.")}{" "}
              <button
                type="button"
                className="btn small"
                onClick={() =>
                  usage.isFetchNextPageError
                    ? usage.fetchNextPage()
                    : usage.refetch()
                }
              >
                {translate("Retry")}
              </button>
            </p>
          )}
          {!!elements.length && (
            <>
              <div className="element-table" id="usage-elements-list">
                <table
                  className="usage-elements-table"
                  aria-label={translate("Usage in Elements")}
                >
                  <thead>
                    <tr>
                      <th scope="col">{translate("Element")}</th>
                      <th scope="col">{translate("Type")}</th>
                      <th scope="col">{translate("Status")}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {visibleElements.map((item) => (
                      <tr key={item.id} className="element-row">
                        <th scope="row">
                          <div
                            className="chip small element usage-element"
                            data-id={item.id}
                          >
                            <div className="chip-content">
                              <a href={item.url} className="label-link">
                                <span>{item.title}</span>
                              </a>
                            </div>
                          </div>
                        </th>
                        <td>{item.type}</td>
                        <td>
                          <span className="usage-status">
                            <span
                              className={classes(
                                "status",
                                item.status.toLowerCase(),
                              )}
                              aria-hidden="true"
                            />
                            {translate(item.status)}
                          </span>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {elementTotal > 5 && (
                <div className="element-usage-controls">
                  {(usage.hasNextPage || !showAllElements) && (
                    <button
                      type="button"
                      className="btn small element-usage-toggle"
                      aria-controls="usage-elements-list"
                      disabled={usage.isFetchingNextPage}
                      onClick={() => {
                        setShowAllElements(true);
                        if (showAllElements || elements.length <= 5) {
                          void usage.fetchNextPage();
                        }
                      }}
                    >
                      {usage.isFetchingNextPage
                        ? translate("Loading element usage…")
                        : translate("Show more")}
                    </button>
                  )}
                  {showAllElements && elements.length > 5 && (
                    <button
                      type="button"
                      className="btn small element-usage-toggle"
                      aria-expanded="true"
                      aria-controls="usage-elements-list"
                      onClick={() => setShowAllElements(false)}
                    >
                      {translate("Show fewer")}
                    </button>
                  )}
                  <span className="muted" role="status">
                    {translate("Showing {count} of {total}", {
                      count: visibleElements.length.toLocaleString(),
                      total: elementTotal.toLocaleString(),
                    })}
                  </span>
                </div>
              )}
            </>
          )}
        </UsagePanel>

        <DiagnosticsGrid>
          <UsagePanel aria-labelledby="form-configuration-title">
            <div className="section-heading">
              <h2 id="form-configuration-title">
                {translate("Form configuration")}
              </h2>
            </div>
            <ConfigurationStatusChips
              id="form-notifications"
              label={translate("Notifications")}
              items={notifications.map((item) => ({
                key: item.uid,
                name: item.name,
                enabled: item.enabled,
                type: notificationTypeName(item.className),
              }))}
            />
            <ConfigurationStatusChips
              id="form-integrations"
              label={translate("Integrations")}
              items={integrations.map((item) => ({
                key: item.id,
                name: item.name,
                enabled: item.enabled,
              }))}
            />
            <div className="configuration-section">
              <h3>
                {translate("Field types")}
                <span className="count">{types.length}</span>
              </h3>
              <div className="field-type-list">
                {types.length ? (
                  types.map(([name, total]) => (
                    <span className="type-chip" key={name}>
                      {translate(name)}
                      <b>{total}</b>
                    </span>
                  ))
                ) : (
                  <span className="muted">{translate("No fields yet.")}</span>
                )}
              </div>
            </div>
            <div className="configuration-section pages-summary configuration-counts">
              <h3>
                {translate("Pages")}
                <span className="count">{pages.length}</span>
              </h3>
              {hideRules && (
                <h3 id="configuration-rules">
                  {translate("Rules")}
                  <span className="count" title={translate("Enabled")}>
                    {enabledRuleCount}
                  </span>
                </h3>
              )}
            </div>
            {showSites && (
              <ConfigurationStatusChips
                id="form-sites"
                label={translate("Sites")}
                items={sites.map((site) => ({
                  key: site.id,
                  name: site.name,
                  enabled: site.enabled,
                  badge: site.id,
                }))}
              />
            )}
            <p className="muted panel-footnote">
              {translate(
                "Reflects current builder settings and may include unsaved changes.",
              )}
            </p>
          </UsagePanel>
          <UsagePanel aria-labelledby="form-diagnostics-title">
            <div className="section-heading">
              <h2 id="form-diagnostics-title">{translate("Diagnostics")}</h2>
            </div>
            <dl className="diagnostics-details">
              {details.map(([label, value, status]) => (
                <div key={label}>
                  <dt>{label}</dt>
                  <dd>
                    {status !== undefined ? (
                      <span className="diagnostics-status">
                        <UsageStatusIndicator enabled={status} />
                        {value}
                      </span>
                    ) : label === translate("Handle") ? (
                      <code>{value}</code>
                    ) : (
                      value
                    )}
                  </dd>
                </div>
              ))}
            </dl>
            {stats.data && (
              <p className="muted panel-footnote">
                {translate("Snapshot")}:{" "}
                {new Date(stats.data.generatedAt).toLocaleString()}
              </p>
            )}
          </UsagePanel>
        </DiagnosticsGrid>
      </UsageContent>
    </FormSettingsContainer>
  );
};
