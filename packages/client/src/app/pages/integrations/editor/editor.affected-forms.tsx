import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import type { FC } from "react";
import { Link } from "react-router-dom";
import {
  getIntegrationDeadline,
  integrationLocale,
} from "../integration-deadline";
import { useAffectedFormList } from "../integration-status.queries";
import {
  AffectedFormIntegrationName,
  AffectedFormsPanel,
  DeadlineCountdown,
} from "./editor.empty.styles";

export type AffectedFormGroup = "attention" | "upcoming";

type AffectedIntegration = {
  id: number;
  name: string;
  model?: string;
  date?: string;
  status?: string;
};

const relativeDateFormat = new Intl.RelativeTimeFormat(integrationLocale, {
  numeric: "auto",
});

const IntegrationDeadline: FC<{ integration: AffectedIntegration }> = ({
  integration: { date, status },
}) => {
  const deadline = getIntegrationDeadline(date);
  if (!deadline) {
    return <>—</>;
  }

  const { formattedDate, daysLeft, tone } = deadline;
  const countdown = relativeDateFormat.format(daysLeft, "day");
  return (
    <>
      <DeadlineCountdown $tone={status === "retired" ? "error" : tone}>
        {status === "retired"
          ? translate("Retired {countdown}", { countdown })
          : countdown}
      </DeadlineCountdown>{" "}
      <time dateTime={date}>
        {translate("({date})", { date: formattedDate })}
      </time>
    </>
  );
};

export const AffectedForms: FC<{
  group: AffectedFormGroup;
  integrationIds: number[];
  integrations: AffectedIntegration[];
  iconsById: ReadonlyMap<string, string | undefined>;
}> = ({ group, integrationIds, integrations, iconsById }) => {
  const { data, isPending, isError } = useAffectedFormList(integrationIds);
  const integrationsById = new Map(
    integrations.map((item) => {
      const iconSvg = iconsById.get(String(item.id));
      return [
        item.id,
        { ...item, iconSvg: iconSvg ? DOMPurify.sanitize(iconSvg) : undefined },
      ];
    }),
  );

  return (
    <AffectedFormsPanel
      id="integration-affected-forms"
      data-tone={group === "attention" ? "error" : "warning"}
      aria-labelledby="integration-affected-forms-heading"
    >
      <h3 id="integration-affected-forms-heading">
        <i
          className={
            group === "attention"
              ? "fa-solid fa-circle-exclamation"
              : "fa-solid fa-triangle-exclamation"
          }
          aria-hidden="true"
        />
        {group === "attention"
          ? translate("Forms using integrations that need attention")
          : translate("Forms with upcoming integration changes")}
      </h3>
      {isPending && <p role="status">{translate("Loading affected forms…")}</p>}
      {(isError || data === null) && (
        <p role="status">{translate("Affected forms are unavailable.")}</p>
      )}
      {data?.length === 0 && (
        <p>{translate("No forms are affected by these changes.")}</p>
      )}
      {!!data?.length && (
        <div>
          <table aria-labelledby="integration-affected-forms-heading">
            <thead>
              <tr>
                <th scope="col">{translate("Form")}</th>
                <th scope="col">{translate("Integration")}</th>
                <th scope="col">{translate("Deadline")}</th>
              </tr>
            </thead>
            {data.map(
              ({ id, name, site, integrations: usedIntegrationIds }) => {
                const affectedIntegrations = usedIntegrationIds
                  .map((integrationId) => integrationsById.get(integrationId))
                  .filter((integration) => integration !== undefined)
                  .sort((a, b) => a.name.localeCompare(b.name));
                const rows = affectedIntegrations.length
                  ? affectedIntegrations
                  : [null];

                return (
                  <tbody key={id}>
                    {rows.map((integration, index) => (
                      <tr key={integration?.id ?? "unknown"}>
                        {index === 0 && (
                          <th scope="rowgroup" rowSpan={rows.length}>
                            <Link
                              to={{
                                pathname: `/forms/${id}`,
                                search: site
                                  ? `?site=${encodeURIComponent(site)}`
                                  : "",
                              }}
                            >
                              {name}
                            </Link>
                          </th>
                        )}
                        <td>
                          <AffectedFormIntegrationName>
                            {integration?.iconSvg && (
                              <span
                                aria-hidden="true"
                                dangerouslySetInnerHTML={{
                                  __html: integration.iconSvg,
                                }}
                              />
                            )}
                            <span>
                              {integration?.name ?? "—"}
                              {integration?.model && ` ${integration.model}`}
                            </span>
                          </AffectedFormIntegrationName>
                        </td>
                        <td>
                          {integration ? (
                            <IntegrationDeadline integration={integration} />
                          ) : (
                            "—"
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                );
              },
            )}
          </table>
        </div>
      )}
    </AffectedFormsPanel>
  );
};
