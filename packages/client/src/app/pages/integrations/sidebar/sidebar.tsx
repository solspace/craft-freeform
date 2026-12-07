import { Search } from "@components/search/search";
import translate from "@ff-client/utils/translations";
import type { FC } from "react";
import { useState } from "react";
import { NavLink } from "react-router-dom";

import { useIntegrationStatus } from "../integration-status.queries";
import { useTitlebarFavorites } from "../titlebar-favorites";

import { EntryComponent } from "./sidebar.entry";
import { useIntegrationNavigation } from "./sidebar.queries";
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
  const { data = [], dataUpdatedAt } = useIntegrationNavigation();
  const { data: status } = useIntegrationStatus();
  const affectedIds = new Set(status?.saved.map(({ id }) => String(id)));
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
            <i className="fa-solid fa-list-check" aria-hidden="true" />
            <span>{translate("Integration Status")}</span>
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
                  navigationUpdatedAt={dataUpdatedAt}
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
                  navigationUpdatedAt={dataUpdatedAt}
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
