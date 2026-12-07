import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import type { FC } from "react";
import { Link } from "react-router-dom";

import {
  formatIntegrationCountdown,
  getIntegrationDeadline,
  getIntegrationNoticeAnchor,
  integrationLocale,
} from "../integration-deadline";
import {
  type AffectedForm,
  type IntegrationNotice,
  useAffectedFormList,
} from "../integration-status.queries";
import {
  ConnectionErrorLabel,
  ConnectionErrorSince,
  DeadlineCountdown,
  DeadlineDetail,
  StatusActions,
  StatusMessage,
  StatusTableFrame,
  StatusTitle,
} from "./editor.empty.styles";

export type StatusTableEntry = {
  id: number;
  name: string;
  iconSvg?: string;
  path: string;
  message: string;
  connectionError?: boolean;
  connectionErrorSince?: number | null;
  date?: string;
  status?: IntegrationNotice["status"];
  source?: string;
};

const connectionDateFormat = new Intl.DateTimeFormat(integrationLocale, {
  dateStyle: "medium",
  timeStyle: "short",
});

const ConnectionFailureStart: FC<{ timestamp: number }> = ({ timestamp }) => {
  const date = new Date(timestamp * 1000);
  return (
    <ConnectionErrorSince dateTime={date.toISOString()}>
      {translate("Identified on {date}", {
        date: connectionDateFormat.format(date),
      })}
    </ConnectionErrorSince>
  );
};

const IntegrationDeadline: FC<Pick<StatusTableEntry, "date" | "status">> = ({
  date,
  status,
}) => {
  const deadline = getIntegrationDeadline(date);
  if (!deadline) return null;

  const { formattedDate, daysLeft, tone } = deadline;
  const countdown = formatIntegrationCountdown(daysLeft);
  return (
    <DeadlineDetail>
      <DeadlineCountdown $tone={status === "retired" ? "error" : tone}>
        {status === "retired"
          ? translate("Retired {countdown}", { countdown })
          : countdown}
      </DeadlineCountdown>
      <time dateTime={date}>
        {translate("({date})", { date: formattedDate })}
      </time>
    </DeadlineDetail>
  );
};

const AffectedFormLinks: FC<{ forms?: AffectedForm[] }> = ({ forms = [] }) => {
  if (!forms.length) {
    return <small>{translate("None")}</small>;
  }

  const remaining = forms.length - 3;

  return (
    <>
      {forms.slice(0, 3).map(({ id, name, site }, index) => (
        <span key={id}>
          {index > 0 && ", "}
          <Link
            to={{
              pathname: `/forms/${id}`,
              search: site ? `?site=${encodeURIComponent(site)}` : "",
            }}
          >
            {name}
          </Link>
        </span>
      ))}
      {remaining > 0 && (
        <small>
          {" "}
          {translate("and {count} more", {
            count: remaining.toLocaleString(integrationLocale),
          })}
        </small>
      )}
    </>
  );
};

export const StatusTable: FC<{
  entries: StatusTableEntry[];
  integrationIds: number[];
}> = ({ entries, integrationIds }) => {
  const { data, isPending, isError } = useAffectedFormList(integrationIds);
  const formStatus =
    isError || data === null || !integrationIds.length
      ? translate("Affected forms are unavailable.")
      : isPending
        ? translate("Loading affected forms…")
        : undefined;

  const formsByIntegration = new Map<number, AffectedForm[]>();
  for (const form of data ?? []) {
    for (const id of form.integrations) {
      const forms = formsByIntegration.get(id) ?? [];
      forms.push(form);
      formsByIntegration.set(id, forms);
    }
  }

  const entriesByIntegration = new Map<number, StatusTableEntry[]>();
  for (const entry of entries) {
    const items = entriesByIntegration.get(entry.id) ?? [];
    items.push(entry);
    entriesByIntegration.set(entry.id, items);
  }

  return (
    <StatusTableFrame>
      <table>
        <thead>
          <tr>
            <th scope="col">{translate("Integration")}</th>
            <th scope="col">{translate("Details")}</th>
            <th scope="col">{translate("Affected forms")}</th>
            <th scope="col">{translate("Actions")}</th>
          </tr>
        </thead>
        <tbody>
          {Array.from(entriesByIntegration, ([id, items]) => {
            const [{ iconSvg, name, path }] = items;
            const sources = [
              ...new Set(
                items.flatMap(({ source }) => (source ? [source] : [])),
              ),
            ];

            return (
              <tr key={id}>
                <th scope="row">
                  <StatusTitle>
                    {iconSvg && (
                      <span
                        aria-hidden="true"
                        dangerouslySetInnerHTML={{
                          __html: DOMPurify.sanitize(iconSvg),
                        }}
                      />
                    )}
                    {name}
                  </StatusTitle>
                </th>
                <td>
                  {items.map(
                    ({
                      message,
                      date,
                      status,
                      connectionError,
                      connectionErrorSince,
                    }) => (
                      <StatusMessage
                        id={
                          date &&
                          (status === "retiring" || status === "upgrade")
                            ? getIntegrationNoticeAnchor(id, status, date)
                            : undefined
                        }
                        tabIndex={
                          date &&
                          (status === "retiring" || status === "upgrade")
                            ? -1
                            : undefined
                        }
                        key={JSON.stringify([
                          status,
                          date,
                          message,
                          connectionError,
                        ])}
                      >
                        <div>
                          {connectionError && (
                            <>
                              <ConnectionErrorLabel>
                                {translate("Connection error")}
                              </ConnectionErrorLabel>
                              {message && ". "}
                            </>
                          )}
                          {message}
                        </div>
                        {connectionErrorSince != null && (
                          <ConnectionFailureStart
                            timestamp={connectionErrorSince}
                          />
                        )}
                        <IntegrationDeadline date={date} status={status} />
                      </StatusMessage>
                    ),
                  )}
                </td>
                <td>
                  {formStatus ? (
                    <small>{formStatus}</small>
                  ) : (
                    <AffectedFormLinks forms={formsByIntegration.get(id)} />
                  )}
                </td>
                <td>
                  <StatusActions>
                    <Link
                      aria-label={translate("Review {integration}", {
                        integration: name,
                      })}
                      className="btn small"
                      to={path}
                    >
                      {translate("Review")}
                    </Link>
                    {sources.map((source) => (
                      <a
                        key={source}
                        aria-label={translate("Provider notice")}
                        className="btn small"
                        href={source}
                        target="_blank"
                        rel="noreferrer"
                      >
                        <span>{translate("Notice")}</span>
                        <i
                          className="fa-solid fa-up-right-from-square"
                          aria-hidden="true"
                        />
                      </a>
                    ))}
                  </StatusActions>
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </StatusTableFrame>
  );
};
