import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { HeaderContainer } from "@components/layout/blocks/header-container";
import { LoadingText } from "@components/loaders/loading-text/loading-text";
import { useSaveShortcut } from "@ff-client/hooks/use-save-shortcut";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { useEffect, useState } from "react";
import { useNavigate, useParams, useSearchParams } from "react-router-dom";

import { SettingsLayout } from "../settings/settings.layout";

import { PermissionPresets } from "./limited-users.preset-picker";
import {
  applyPermissionPreset,
  type PermissionPresetId,
  permissionPresets,
} from "./limited-users.presets";
import {
  useLimitedUsersMutation,
  useLimitedUsersSingleQuery,
} from "./limited-users.queries";
import {
  GroupWrapper,
  List,
  ProfileFields,
  SettingsPage,
} from "./limited-users.styles";
import { ItemBlock } from "./limited-users.sub-components";
import type { Item, RecursiveUpdate } from "./limited-users.types";
import { getHiddenPropertyGroups } from "./limited-users.visibility";

export const LimitedUsersDetail: React.FC = () => {
  const { id } = useParams();
  const [searchParams] = useSearchParams();
  const requestedCopy = searchParams.get("duplicate");
  const copySource =
    id === "new" && /^[1-9]\d*$/.test(requestedCopy ?? "")
      ? requestedCopy
      : null;
  const { data, isFetching, isError } = useLimitedUsersSingleQuery(
    copySource ?? id,
  );
  const copyUnavailable = !!copySource && (isError || !data);
  const navigate = useNavigate();

  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [state, setState] = useState<Item[]>([]);
  const [presetUndo, setPresetUndo] = useState<Item[] | null>(null);
  const [presetMessage, setPresetMessage] = useState("");
  const mutation = useLimitedUsersMutation(id);

  useEffect(() => {
    if (data) {
      setName(
        copySource
          ? translate("Copy of {name}", { name: data.name })
          : data.name,
      );
      setDescription(data.description);
      setState(data.items);
      setPresetUndo(null);
      setPresetMessage("");
    }
  }, [copySource, data]);

  const applyPreset = (presetId: PermissionPresetId): void => {
    setPresetUndo(state);
    setState(applyPermissionPreset(state, presetId));
    const preset = permissionPresets.find(({ id }) => id === presetId);
    setPresetMessage(
      translate("{preset} applied. Review the options below, then Save.", {
        preset: translate(preset.label),
      }),
    );
  };

  const undoPreset = (): void => {
    if (!presetUndo) return;
    setState(presetUndo);
    setPresetUndo(null);
    setPresetMessage(translate("Previous options restored."));
  };

  const updateValue: RecursiveUpdate = (id, updates): void => {
    const updateItem = (items: Item[], path?: string): Item[] => {
      return items.map((item) => {
        const currentPath = path ? `${path}.${item.id}` : item.id;
        if (currentPath === id) {
          return { ...item, ...updates };
        }

        if (item.children) {
          return {
            ...item,
            children: updateItem(item.children, currentPath),
          };
        }

        return item;
      });
    };

    setState((prev) => updateItem(prev));
  };

  const triggerSave =
    (goBack: boolean = true) =>
    (): void => {
      if (copyUnavailable) return;

      mutation.mutate(
        { name, description, items: state },
        {
          onSuccess: (response) => {
            setPresetUndo(null);
            setPresetMessage("");
            if (goBack) {
              navigate(`/settings/limited-users`);
            } else if (copySource && response?.data.id) {
              navigate(`/settings/limited-users/${response.data.id}`, {
                replace: true,
              });
            }

            notifications.success(translate("Permission profile saved."));
          },
        },
      );
    };

  useSaveShortcut(triggerSave(false));

  const hiddenPropertyGroups = getHiddenPropertyGroups(state);
  const visibleSections = state.filter(
    (item) =>
      item.id !== "props" ||
      item.children?.some((child) => !hiddenPropertyGroups.has(child.id)),
  );

  if (!data && isFetching) {
    return <div>{translate("Loading...")}</div>;
  }

  return (
    <SettingsPage>
      <Breadcrumb
        id="settings"
        label={translate("Settings")}
        url=".."
        external
      />
      <Breadcrumb
        id="limited-users"
        label={translate("Limited Users")}
        url="settings/limited-users"
      />
      <Breadcrumb
        id="limited-users-id"
        label={copySource ? name : data?.name}
        url={`settings/limited-users/${id}`}
      />

      <SettingsLayout
        activeKey="limited-users"
        header={
          <HeaderContainer headingClassName="cp-h1">
            {translate("Limited Users")}
          </HeaderContainer>
        }
        footer={
          <button
            type="button"
            className="btn submit"
            disabled={mutation.isPending || copyUnavailable}
            onClick={triggerSave()}
          >
            <LoadingText
              loading={mutation.isPending}
              loadingText={translate("Saving")}
              spinner
            >
              {translate("Save")}
            </LoadingText>
          </button>
        }
      >
        {copyUnavailable ? (
          <p role="alert">
            {translate("Could not load the permission profile to duplicate.")}
          </p>
        ) : (
          <GroupWrapper>
            <PermissionPresets
              items={state}
              disabled={!data || isFetching || mutation.isPending}
              canUndo={presetUndo !== null}
              onApply={applyPreset}
              onUndo={undoPreset}
            />
            <div className="visually-hidden" role="status" aria-live="polite">
              {presetMessage}
            </div>
            <ProfileFields>
              <div className="profile-field">
                <div className="heading">
                  <label htmlFor="limited-user-name">{translate("Name")}</label>
                  <div className="instructions" id="limited-user-name-help">
                    {translate("Name this permission profile.")}
                  </div>
                </div>
                <div className="input">
                  <input
                    id="limited-user-name"
                    className="cp-form-control"
                    type="text"
                    aria-describedby="limited-user-name-help"
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                  />
                </div>
              </div>
              <div className="profile-field">
                <div className="heading">
                  <label htmlFor="limited-user-description">
                    {translate("Description")}
                  </label>
                  <div
                    className="instructions"
                    id="limited-user-description-help"
                  >
                    {translate("Describe who should use this profile.")}
                  </div>
                </div>
                <div className="input">
                  <textarea
                    id="limited-user-description"
                    className="cp-form-control"
                    aria-describedby="limited-user-description-help"
                    rows={3}
                    value={description}
                    onChange={(event) => setDescription(event.target.value)}
                  />
                </div>
              </div>
            </ProfileFields>

            <List>
              {visibleSections.map((item) => (
                <ItemBlock
                  key={item.id}
                  item={item}
                  updateValue={updateValue}
                  hiddenPropertyGroups={hiddenPropertyGroups}
                />
              ))}
            </List>
          </GroupWrapper>
        )}
      </SettingsLayout>
    </SettingsPage>
  );
};
