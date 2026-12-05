import config from "@config/freeform/freeform.config";
import classes from "@ff-client/utils/classes";
import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import type React from "react";
import type { FC } from "react";
import { NavLink, useLocation } from "react-router-dom";
import { useConnectionErrors } from "../editor/titlebar/titlebar.queries";
import { integrationSidebarLabel } from "../integration-label";

import type { Entry } from "./sidebar.queries";
import {
  Icon,
  Integration,
  IntegrationTitle,
  StatusIndicator,
  Version,
} from "./sidebar.styles";

type Props = {
  entry: Entry;
  navigationUpdatedAt: number;
  hasWarning: boolean;
};

export const EntryComponent: FC<Props> = ({
  entry,
  navigationUpdatedAt,
  hasWarning,
}): React.JSX.Element => {
  const edition = config.editions.edition;
  const { pathname: currentUrl } = useLocation();

  const type = entry.type;
  const title = entry.type.name;
  const sidebarLabel = integrationSidebarLabel(title, type.shortName);
  const sidebarTitle = translate(sidebarLabel);
  const fullTitle = sidebarLabel !== title ? translate(title) : undefined;

  const isStatusActive = entry.instances.length > 0;
  const isUnsupportedEdition =
    entry.type.editions.length > 0 && !entry.type.editions.includes(edition);

  const hasError =
    useConnectionErrors(entry.instances, navigationUpdatedAt).length > 0 &&
    !isUnsupportedEdition &&
    config.permissions.integrations === "manage";

  const instances = entry.instances.length;
  const indicatorText = instances > 1 ? instances : "";

  let url = `${type.type}/${type.shortName}`;
  const isActive = currentUrl.includes(url);
  if (instances > 0) {
    url += `/${entry.instances[0].id}`;
  }

  return (
    <Integration>
      <NavLink
        to={url}
        title={fullTitle === sidebarTitle ? undefined : fullTitle}
        className={classes(
          isActive && "active",
          hasError && "connection-error",
          hasWarning && !hasError && "integration-warning",
          isUnsupportedEdition && "unsupported",
        )}
      >
        <StatusIndicator
          title={
            isStatusActive && !hasError && !hasWarning && !isUnsupportedEdition
              ? translate("Configured")
              : undefined
          }
          className={classes(
            isStatusActive && !isUnsupportedEdition && "active",
            isUnsupportedEdition && "unsupported",
          )}
        >
          {indicatorText}
        </StatusIndicator>

        {entry.type.iconSvg && (
          <Icon
            dangerouslySetInnerHTML={{
              __html: DOMPurify.sanitize(entry.type.iconSvg),
            }}
          />
        )}
        {!entry.type.iconSvg && (
          <Icon>
            <i className="fa-solid fa-cog" />
          </Icon>
        )}

        <IntegrationTitle>
          {sidebarTitle}
          {(hasError || hasWarning) && (
            <span className="visually-hidden">
              {" "}
              {translate(hasError ? "Error" : "Warning")}
            </span>
          )}
        </IntegrationTitle>
        {type.version && <Version>{type.version}</Version>}
      </NavLink>
    </Integration>
  );
};
