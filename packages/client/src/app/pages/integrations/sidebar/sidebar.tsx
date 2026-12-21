import { Search } from "@components/search/search";
import { Icon } from "@ff-client/assets/icons/icon";
import translate from "@ff-client/utils/translations";
import type { FC } from "react";
import { createElement, useState } from "react";
import { NavLink } from "react-router-dom";

import { integrationLocale } from "../integration-deadline";
import { useIntegrationOverview } from "../integration-overview";
import { useTitlebarFavorites } from "../titlebar-favorites";

import { EntryComponent } from "./sidebar.entry";
import {
  Category,
  CategoryList,
  CategoryTitle,
  IntegrationList,
  SearchWrapper,
  SidebarNavigation,
  StatusNavigationItem,
} from "./sidebar.styles";

export const Sidebar: FC = () => {
  const { navigation, notices, attentionIds, upcomingIds, statusKnown } =
    useIntegrationOverview();
  const { data = [] } = navigation;
  const affectedIds = new Set(notices.data?.saved.map(({ id }) => String(id)));
  const count = new Set([...attentionIds, ...upcomingIds]).size;
  const countLabel = count.toLocaleString(integrationLocale);
  const badgeLabel = [
    attentionIds.size &&
      `${attentionIds.size.toLocaleString(integrationLocale)} ${translate(
        attentionIds.size === 1 ? "Needs attention" : "Need attention",
      )}`,
    upcomingIds.size &&
      `${upcomingIds.size.toLocaleString(integrationLocale)} ${translate(
        upcomingIds.size === 1 ? "Upcoming change" : "Upcoming changes",
      )}`,
  ]
    .filter(Boolean)
    .join(" · ");
  const hasWarning = (entry: (typeof data)[number]["entries"][number]) =>
    entry.instances.some(
      ({ id }) =>
        Boolean(entry.type.settingsWarning) || affectedIds.has(String(id)),
    );

  const { hasFavorite } = useTitlebarFavorites();

  const [query, setQuery] = useState("");

  const filteredData = data
    .map((category) => ({
      ...category,
      entries: category.entries.filter(
        (entry) =>
          entry.type.name.toLowerCase().includes(query.toLowerCase()) ||
          entry.instances.some((instance) =>
            instance.name.toLowerCase().includes(query.toLowerCase()),
          ),
      ),
    }))
    .filter((category) => category.entries.length > 0);

  const favorites = filteredData.flatMap((category) =>
    category.entries.filter((entry) => hasFavorite(entry.type)),
  );

  const categorizedData = filteredData
    .map((category) => ({
      ...category,
      entries: category.entries.filter((entry) => !hasFavorite(entry.type)),
    }))
    .filter((category) => category.entries.length > 0);

  return (
    <SidebarNavigation>
      <SearchWrapper>
        <StatusNavigationItem as="div">
          <NavLink to="/integrations" end>
            <Icon name="listCheck" aria-hidden="true" />
            <span>{translate("Integration Status")}</span>
            {statusKnown && count > 0 && (
              <>
                {createElement(
                  "craft-badge",
                  {
                    fill: attentionIds.size ? "danger" : "warning",
                    size: "small",
                    "no-prefix": "",
                    title: badgeLabel,
                    "aria-hidden": true,
                  },
                  countLabel,
                )}
                <span className="visually-hidden"> {badgeLabel}</span>
              </>
            )}
          </NavLink>
        </StatusNavigationItem>
        <Search query={query} setQuery={setQuery} />
      </SearchWrapper>

      <CategoryList>
        {favorites.length > 0 && (
          <Category key="favorites">
            <CategoryTitle>{translate("Favorites")}</CategoryTitle>
            <IntegrationList>
              {favorites.map((entry) => (
                <EntryComponent
                  key={entry.type.shortName}
                  entry={entry}
                  hasWarning={hasWarning(entry)}
                />
              ))}
            </IntegrationList>
          </Category>
        )}

        {categorizedData.map((category) => (
          <Category key={category.handle}>
            <CategoryTitle>{category.title}</CategoryTitle>
            <IntegrationList>
              {category.entries.map((entry) => (
                <EntryComponent
                  key={entry.type.shortName}
                  entry={entry}
                  hasWarning={hasWarning(entry)}
                />
              ))}
            </IntegrationList>
          </Category>
        ))}
      </CategoryList>
    </SidebarNavigation>
  );
};
