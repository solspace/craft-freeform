/** biome-ignore-all lint/a11y/noRedundantRoles: The stacked layout changes table display properties, so keep the table roles explicit. */
import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import type { FC } from "react";
import { integrationLocale } from "../integration-deadline";
import { useProviderUpdates } from "../provider-updates.queries";
import { useIntegrationNavigation } from "../sidebar/sidebar.queries";
import {
  ProviderName,
  ProviderUpdateDetailsLink,
  ProviderUpdateLabel,
  ProviderUpdatesArchiveLink,
  ProviderUpdatesDescription,
  ProviderUpdatesIntro,
  ProviderUpdatesLegend,
  ProviderUpdatesSection,
  ProviderUpdatesTable,
  ProviderUpdatesTableFrame,
} from "./editor.provider-updates.styles";

const impactLabels = {
  affected: "Affected",
  conditional: "Some setups",
  unaffected: "No action",
  reviewing: "Under review",
};

const impactLegend = [
  ["affected", "The provider change requires a Freeform update."],
  [
    "conditional",
    "Some setups may need a settings change, such as a model or field mapping.",
  ],
  ["unaffected", "Freeform needs no changes."],
  ["reviewing", "We’re still checking how this change affects Freeform."],
] as const;

const dateFormat = new Intl.DateTimeFormat(integrationLocale, {
  dateStyle: "medium",
  timeZone: "UTC",
});

export const ProviderUpdatesDocsLink: FC<{ archive: string }> = ({
  archive,
}) => (
  <ProviderUpdatesArchiveLink
    className="btn"
    href={archive}
    target="_blank"
    rel="noreferrer"
  >
    <span>{translate("Provider Updates in Docs")}</span>
    <i className="fa-solid fa-up-right-from-square" aria-hidden="true" />
  </ProviderUpdatesArchiveLink>
);

export const ProviderUpdates: FC = () => {
  const navigation = useIntegrationNavigation();
  const { data, isPending, isError } = useProviderUpdates();

  if (data?.enabled === false) {
    return null;
  }

  const icons = new Map<string, string>();
  for (const { entries } of navigation.data ?? []) {
    for (const { type } of entries) {
      if (type.iconSvg) {
        icons.set(type.name.toLowerCase(), type.iconSvg);
      }
    }
  }

  return (
    <ProviderUpdatesSection aria-labelledby="provider-updates-heading">
      <h2 id="provider-updates-heading">
        {translate("Recent Provider Updates")}
      </h2>
      <ProviderUpdatesIntro>
        <ProviderUpdatesDescription>
          {translate(
            "This feed can include updates from providers you don’t use. Check each announcement to see if it applies to this installation.",
          )}
        </ProviderUpdatesDescription>
        {data?.archive && <ProviderUpdatesDocsLink archive={data.archive} />}
      </ProviderUpdatesIntro>
      {isPending && (
        <p role="status">{translate("Loading provider updates…")}</p>
      )}
      {(isError || data?.updates === null) && (
        <p role="status">
          {translate("Provider updates are temporarily unavailable.")}
        </p>
      )}
      {data?.updates?.length === 0 && (
        <p>{translate("No provider updates yet.")}</p>
      )}
      {!!data?.updates?.length && (
        <>
          <ProviderUpdatesTableFrame>
            <ProviderUpdatesTable
              role="table"
              aria-labelledby="provider-updates-heading"
            >
              <thead role="rowgroup">
                <tr role="row">
                  <th scope="col" role="columnheader">
                    {translate("Provider")}
                  </th>
                  <th scope="col" role="columnheader">
                    {translate("Announcement")}
                  </th>
                  <th scope="col" role="columnheader">
                    {translate("Freeform impact")}
                  </th>
                </tr>
              </thead>
              <tbody role="rowgroup">
                {data.updates.map((update) => {
                  const provider = update.provider.toLowerCase();
                  const icon = icons.get(
                    provider === "salesforce" ? "salesforce crm" : provider,
                  );

                  return (
                    <tr key={update.id} role="row">
                      <th scope="row" role="rowheader">
                        <ProviderName>
                          {icon && (
                            <span
                              aria-hidden="true"
                              dangerouslySetInnerHTML={{
                                __html: DOMPurify.sanitize(icon),
                              }}
                            />
                          )}
                          <strong>{update.provider}</strong>
                        </ProviderName>
                        <time dateTime={update.date}>
                          {dateFormat.format(new Date(update.date))}
                        </time>
                      </th>
                      <td role="cell">
                        <ProviderUpdateDetailsLink
                          href={`${data.archive}#${update.id}`}
                          target="_blank"
                          rel="noreferrer"
                          aria-label={translate(
                            "View details for {announcement}",
                            {
                              announcement: update.title,
                            },
                          )}
                        >
                          <strong>{update.title}</strong>
                          <p>{update.summary}</p>
                          <span>
                            {translate("View details")}
                            <i
                              className="fa-solid fa-up-right-from-square"
                              aria-hidden="true"
                            />
                          </span>
                        </ProviderUpdateDetailsLink>
                      </td>
                      <td role="cell">
                        <ProviderUpdateLabel $impact={update.impact}>
                          {translate(impactLabels[update.impact])}
                        </ProviderUpdateLabel>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </ProviderUpdatesTable>
          </ProviderUpdatesTableFrame>
          <ProviderUpdatesLegend
            aria-label={translate("Freeform impact legend")}
          >
            {impactLegend.map(([impact, description]) => (
              <div key={impact}>
                <dt>
                  <ProviderUpdateLabel $impact={impact}>
                    {translate(impactLabels[impact])}
                  </ProviderUpdateLabel>
                </dt>
                <dd>{translate(description)}</dd>
              </div>
            ))}
          </ProviderUpdatesLegend>
        </>
      )}
    </ProviderUpdatesSection>
  );
};
