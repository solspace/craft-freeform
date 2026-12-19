import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { EmptyBlock } from "@components/empty-block/empty-block";
import { EmptyState } from "@components/empty-state/empty-state";
import { HeaderContainer } from "@components/layout/blocks/header-container";
import { ConfirmationDialog } from "@components/modals/confirmation/confirmation";
import config, { Edition } from "@config/freeform/freeform.config";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { createElement, useState } from "react";
import { Link } from "react-router-dom";

import { SettingsLayout } from "../settings/settings.layout";
import {
  useLimitedUsersDeleteMutation,
  useLimitedUsersQuery,
} from "./limited-users.queries";
import { SettingsPage } from "./limited-users.styles";
import type { ListResponse } from "./limited-users.types";

type Profile = ListResponse[number];
type CheckboxElement = HTMLElement & { checked: boolean };
type SearchElement = HTMLElement & { value: string };

const normalizeSearch = (text: string): string =>
  text.toLocaleLowerCase().normalize("NFD").replace(/\p{M}/gu, "");

const filterProfiles = (
  profiles: ListResponse,
  search: string,
): ListResponse => {
  const terms = normalizeSearch(search).trim().split(/\s+/).filter(Boolean);
  return profiles.filter(({ name, description }) => {
    const text = normalizeSearch(`${name} ${description ?? ""}`);
    return terms.every((term) => text.includes(term));
  });
};

export const LimitedUsers: React.FC = () => {
  const { data, isFetching, isError, refetch } = useLimitedUsersQuery();
  const mutation = useLimitedUsersDeleteMutation();
  const isPro = config.editions.isAtLeast(Edition.Pro);
  const canManage = isPro && config.permissions?.settings === true;
  const [search, setSearch] = useState("");
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [deletion, setDeletion] = useState<Profile[]>([]);
  const profiles = data ?? [];
  const visible = filterProfiles(profiles, search);
  const selectedProfiles = visible.filter(({ id }) => selected.has(id));
  const selectedCount = selectedProfiles.length;
  const allSelected = selectedCount > 0 && selectedCount === visible.length;
  const pending = mutation.isPending;

  const changeSearch = (event: React.FormEvent<SearchElement>) => {
    const value = event.currentTarget.value;
    setSearch(value);
    const matches = filterProfiles(profiles, value);
    setSelected(
      (previous) =>
        new Set(
          matches.filter(({ id }) => previous.has(id)).map(({ id }) => id),
        ),
    );
  };

  const deleteProfiles = () => {
    const ids = deletion.map(({ id }) => id);
    mutation.mutate(ids, {
      onSuccess: (failures) => {
        const deleted = new Set(ids.filter((id) => !failures.includes(id)));
        setSelected(
          (previous) => new Set([...previous].filter((id) => !deleted.has(id))),
        );
        if (failures.length) {
          notifications.error(
            translate("Could not delete all selected permission profiles."),
          );
        } else {
          notifications.notice(translate("Permission profiles deleted."));
        }
      },
    });
  };

  if (!data && isFetching) {
    return <div>Loading...</div>;
  }

  return (
    <SettingsPage>
      <Breadcrumb
        id="settings"
        label={translate("Settings")}
        url="."
        external
      />
      <Breadcrumb
        id="limited-users"
        label={translate("Limited Users")}
        url="settings/limited-users"
      />

      <SettingsLayout
        activeKey="limited-users"
        header={
          <HeaderContainer
            headingClassName="cp-h1"
            extra={
              <div className="ff-settings-table-tools">
                {isPro &&
                  profiles.length > 0 &&
                  createElement("craft-input-search", {
                    label: translate("Search profiles"),
                    placeholder: translate("Search profiles…"),
                    "aria-controls": "limited-users-profiles",
                    disabled: pending,
                    onInput: changeSearch,
                  })}
                {canManage && (
                  <Link to="new" className="btn submit freeform-profile-new">
                    {createElement("craft-icon", {
                      name: "plus",
                      "aria-hidden": true,
                    })}
                    {translate("New profile")}
                  </Link>
                )}
              </div>
            }
          >
            {translate("Limited Users")}
          </HeaderContainer>
        }
      >
        {isPro && (
          <div className="freeform-profile-table">
            {data && data.length > 0 && (
              <table
                id="limited-users-profiles"
                className="cp-table cp-table--spacious cp-table--auto cp-table--flush"
              >
                <caption className="visually-hidden">
                  {translate("Limited Users")}
                </caption>
                <thead>
                  <tr>
                    {canManage && (
                      <th scope="col" className="thin">
                        {createElement(
                          "craft-checkbox",
                          {
                            "label-sr-only": true,
                            checked: allSelected,
                            indeterminate: selectedCount > 0 && !allSelected,
                            disabled: pending || !visible.length,
                            onChange: (
                              event: React.ChangeEvent<CheckboxElement>,
                            ) =>
                              setSelected(
                                new Set(
                                  event.currentTarget.checked
                                    ? visible.map(({ id }) => id)
                                    : [],
                                ),
                              ),
                          },
                          <label slot="label">{translate("Select all")}</label>,
                        )}
                      </th>
                    )}
                    <th scope="col" className="ff-settings-table-name-column">
                      {translate("Name")}
                    </th>
                    <th scope="col" className="ff-settings-table-flex-column">
                      {translate("Description")}
                    </th>
                    {canManage && (
                      <th
                        scope="col"
                        className="thin ff-settings-table-actions"
                      >
                        {translate("Actions")}
                      </th>
                    )}
                  </tr>
                </thead>
                <tbody>
                  {visible.map((item) => (
                    <tr
                      key={item.id}
                      className={
                        selected.has(item.id)
                          ? "cp-table-row is-selected"
                          : "cp-table-row"
                      }
                    >
                      {canManage && (
                        <td className="thin">
                          {createElement(
                            "craft-checkbox",
                            {
                              "label-sr-only": true,
                              checked: selected.has(item.id),
                              disabled: pending,
                              onChange: (
                                event: React.ChangeEvent<CheckboxElement>,
                              ) => {
                                const checked = event.currentTarget.checked;
                                setSelected((previous) => {
                                  const next = new Set(previous);
                                  if (checked) next.add(item.id);
                                  else next.delete(item.id);
                                  return next;
                                });
                              },
                            },
                            <label slot="label">
                              {translate("Select {label}", {
                                label: item.name,
                              })}
                            </label>,
                          )}
                        </td>
                      )}
                      <th scope="row">
                        {canManage ? (
                          <Link to={`${item.id}`}>{item.name}</Link>
                        ) : (
                          item.name
                        )}
                      </th>
                      <td className="freeform-profile-description">
                        {item.description}
                      </td>
                      {canManage && (
                        <td className="thin ff-settings-table-actions">
                          <div className="freeform-profile-actions">
                            <Link
                              to={`new?duplicate=${item.id}`}
                              className="freeform-profile-copy"
                              aria-label={translate("Duplicate {name}", {
                                name: item.name,
                              })}
                              title={translate("Duplicate {name}", {
                                name: item.name,
                              })}
                            >
                              {createElement("craft-icon", {
                                name: "copy",
                                "aria-hidden": true,
                              })}
                            </Link>
                            {createElement("craft-button", {
                              type: "button",
                              size: "small",
                              variant: "danger-plain",
                              icon: "xmark-large",
                              disabled: pending,
                              "aria-label": `${translate("Delete")}: ${item.name}`,
                              title: translate("Delete"),
                              onClick: () => setDeletion([item]),
                            })}
                          </div>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
            {data && data.length > 0 && !visible.length && (
              <p className="ff-settings-table-empty-search" role="status">
                {translate("No results found.")}
              </p>
            )}
            {canManage && profiles.length > 0 && (
              <div className="ff-settings-table-footer">
                <output aria-live="polite">
                  {selectedCount > 0 &&
                    translate("{count} selected", { count: selectedCount })}
                </output>
                {selectedCount > 0 &&
                  createElement(
                    "craft-button",
                    {
                      type: "button",
                      size: "small",
                      variant: "plain",
                      disabled: pending,
                      onClick: () => setSelected(new Set()),
                    },
                    translate("Clear selection"),
                  )}
                {selectedCount > 0 &&
                  createElement(
                    "craft-button",
                    {
                      type: "button",
                      size: "small",
                      variant: "danger-plain",
                      icon: "trash",
                      "data-settings-table-delete-selected": "",
                      disabled: pending,
                      onClick: () => setDeletion(selectedProfiles),
                    },
                    translate("Delete selected"),
                  )}
              </div>
            )}
            {deletion.length > 0 && (
              <ConfirmationDialog
                appearance="settings"
                title={
                  deletion.length === 1
                    ? translate("Delete “{name}”?", { name: deletion[0].name })
                    : translate("Delete selected profiles?")
                }
                message={translate(
                  "Deleting a permission profile is permanent.",
                )}
                onConfirm={deleteProfiles}
                onClose={() => setDeletion([])}
              />
            )}

            {isError && !data && (
              <EmptyState
                framed={false}
                title={translate("Unable to load profiles")}
                description={translate(
                  "Please try again to load your Limited Users profiles.",
                )}
                icon={<LimitedUsersIcon />}
              >
                <button type="button" className="btn" onClick={() => refetch()}>
                  {translate("Try again")}
                </button>
              </EmptyState>
            )}
            {data?.length === 0 && (
              <EmptyState
                framed={false}
                title={translate(
                  canManage
                    ? "Create your first Limited Users profile"
                    : "No Limited Users profiles yet",
                )}
                description={translate(
                  "Simplify the form builder for your team. Choose which fields, settings, and tabs each profile allows, then assign the profile through Craft user permissions.",
                )}
                icon={<LimitedUsersIcon />}
              >
                {canManage && (
                  <Link to="new" className="btn submit">
                    {translate("Create profile")}
                  </Link>
                )}
                <a
                  href="https://docs.solspace.com/craft/freeform/v5/configuration/limited-users/"
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  {translate("View documentation")}
                </a>
              </EmptyState>
            )}
          </div>
        )}

        {!isPro && (
          <EmptyBlock
            lite
            title={translate(
              "Upgrade to the Freeform Pro edition to get access to the Limited Users feature.",
            )}
          />
        )}
      </SettingsLayout>
    </SettingsPage>
  );
};

const LimitedUsersIcon = () => (
  <svg
    aria-hidden="true"
    viewBox="0 0 32 32"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.5"
    strokeLinecap="round"
    strokeLinejoin="round"
    focusable="false"
  >
    <circle cx="13" cy="11" r="4" />
    <path
      d="M5 26v-3a8 8 0 0 1 12-7M22 6a4 4 0 0 1 0 8M21 19l5-2 5 2v5c0 3-5 6-5 6s-5-3-5-6z"
      transform="translate(-2 0)"
    />
  </svg>
);
