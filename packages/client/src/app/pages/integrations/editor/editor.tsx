import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import StringInput from "@components/form-controls/control-types/string/string";
import { LoadingText } from "@components/loaders/loading-text/loading-text";
import config from "@config/freeform/freeform.config";
import { useSaveShortcut } from "@ff-client/hooks/use-save-shortcut";
import type {
  APIError,
  ErrorCollection,
  ErrorList,
} from "@ff-client/types/api";
import { IntegrationType } from "@ff-client/types/integrations";
import type { GenericValue } from "@ff-client/types/properties";
import { PropertyType } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import { generateHandle } from "@ff-client/utils/strings";
import translate from "@ff-client/utils/translations";
import type { FC } from "react";
import { createElement, useEffect, useRef, useState } from "react";
import { NavLink, useNavigate, useParams } from "react-router-dom";
import { integrationLabel } from "../integration-label";
import { useIntegrationNavigation } from "../sidebar/sidebar.queries";
import { EditorInputs } from "./editor.inputs";
import { EditorLoader } from "./editor.loader";
import { VersionUpgradeOverlay } from "./editor.overlay";
import {
  useIntegrationMutation,
  useIntegrationProperties,
} from "./editor.queries";
import {
  ActionsWrapper,
  EditorContainer,
  EditorTabsWrapper,
  EditorWrapper,
  SettingsWarningSwitchLink,
} from "./editor.styles";
import type { IntegrationState } from "./editor.types";
import { Titlebar, type TitlebarInstructions } from "./titlebar/titlebar";

type Params = {
  type: IntegrationType;
  integration: string;
  id: string;
};

export const IntegrationsEditor: FC = () => {
  const navigate = useNavigate();
  const instructions = useRef<TitlebarInstructions>(null);

  const { type, integration, id } = useParams<Params>();
  const { data, isFetching } = useIntegrationProperties(type, integration, id);
  const { data: navData } = useIntegrationNavigation();
  const instructionSection = data?.type.readmeContent
    ? data.type.settingsWarningInstructions
    : undefined;
  const [beforeInstructions, afterInstructions] = translate(
    "For more information on switching, {instructions}.",
  ).split("{instructions}");
  const replacement = navData
    ?.flatMap((category) => category.entries)
    .find(
      ({ type: candidate }) =>
        candidate.type === data?.type.type &&
        candidate.shortName === data.type.settingsWarningReplacement,
    )?.type;

  useEffect(() => {
    if (navData && integration && !id) {
      const category = navData.find((cat) => cat.handle === type);
      if (!category) {
        return;
      }

      const entry = category.entries.find(
        (entry) => entry.type.shortName === integration,
      );

      if (entry) {
        const firstInstance = entry.instances?.[0];
        if (firstInstance) {
          navigate(`/integrations/${type}/${integration}/${firstInstance.id}`);

          return;
        }
      }
    }
  }, [navData, integration, id, navigate, type]);

  const [values, setValues] = useState<IntegrationState>({
    name: "",
    handle: "",
    enabled: true,
    metadata: {},
  });

  const [errors, setErrors] = useState<ErrorList | ErrorCollection>({});
  const { mutate, isPending: isMutating } = useIntegrationMutation(
    data?.type.class,
    id,
    (error: APIError) => {
      if (!error.errors) {
        setErrors({});
        return;
      }

      const list: ErrorList = { metadata: {} };
      Object.entries(error.errors).forEach(([key, messages]) => {
        if (/^metadata\./.test(key)) {
          list.metadata[key.replace(/^metadata\./, "")] = messages;
        } else {
          list[key] = messages;
        }
      });

      setErrors(list);
    },
  );

  useEffect(() => {
    if (isMutating) {
      setErrors({});
    }
  }, [isMutating]);

  useEffect(() => {
    if (data) {
      const metadata = data.properties.reduce(
        (acc, property) => {
          acc[property.handle] = property.value;
          return acc;
        },
        {} as Record<string, GenericValue>,
      );

      setValues({
        name: data.name,
        handle: data.handle,
        enabled: data.enabled,
        metadata,
      });
    }
  }, [data]);

  const canManage = config.permissions.integrations === "manage";
  const isAddNew = id === "new";
  const isLoading = isFetching || !data;
  const pageTitle = data
    ? integrationLabel(data.name || data.type.name, data.type.shortName)
    : undefined;

  useEffect(() => {
    if (!pageTitle) return;
    const previous = document.title;
    document.title = pageTitle;
    return () => {
      document.title = previous;
    };
  }, [pageTitle]);

  const saveHandler = (): void => {
    if (data?.supported) {
      mutate(values);
    }
  };

  useSaveShortcut(saveHandler);

  const currentIntegrationInstances = navData
    ?.find((category) => category.handle === type)
    ?.entries?.find((entry) => entry.type.shortName === integration)?.instances;

  const instanceCount = currentIntegrationInstances?.length || 0;
  const showTabs = instanceCount > 1 || isAddNew;
  const isSingleton = Boolean(data?.type?.singleton);
  const showAddButton =
    canManage &&
    instanceCount > 0 &&
    type !== IntegrationType.Singles &&
    !isSingleton &&
    !isAddNew;

  if (!type || !integration) {
    return null;
  }

  if (isLoading) {
    return (
      <EditorContainer>
        {showTabs && (
          <EditorTabsWrapper>
            {currentIntegrationInstances?.map((instance) => (
              <NavLink
                to={`../${type}/${integration}/${instance.id}`}
                key={instance.id}
              >
                <span>{integrationLabel(instance.name, integration)}</span>
              </NavLink>
            ))}
          </EditorTabsWrapper>
        )}

        <EditorLoader />

        {canManage && (
          <ActionsWrapper className="freeform-form-footer">
            <button type="button" className="btn submit" disabled>
              {translate("Save")}
            </button>
          </ActionsWrapper>
        )}
      </EditorContainer>
    );
  }

  return (
    <EditorContainer>
      <Breadcrumb
        id="integration-edit"
        label={integrationLabel(data.name, data.type.shortName)}
        url={`integrations/${type}/${integration}${id ? `/${id}` : ""}`}
      />

      <VersionUpgradeOverlay integration={data} />

      {showTabs && (
        <EditorTabsWrapper>
          {currentIntegrationInstances.map((instance) => (
            <NavLink
              to={`../${type}/${integration}/${instance.id}`}
              key={instance.id}
            >
              <span>{integrationLabel(instance.name, integration)}</span>
            </NavLink>
          ))}
          {isAddNew && (
            <a className="active">
              <span>{translate("Create a new instance")}</span>
            </a>
          )}
        </EditorTabsWrapper>
      )}

      <EditorWrapper>
        <Titlebar
          key={`${data.type.class}-${data.id ?? "new"}`}
          integration={data}
          instructionsRef={instructions}
          addUrl={
            showAddButton && data.supported
              ? `/integrations/${type}/${integration}/new`
              : undefined
          }
        />

        {data.type.settingsWarning &&
          createElement(
            "craft-callout",
            { variant: "warning" },
            <div>
              <span className="visually-hidden">{translate("Warning")} </span>
              {translate(data.type.settingsWarning)}
              {instructionSection && (
                <>
                  {" "}
                  {beforeInstructions}
                  <a
                    href={`#${instructionSection}`}
                    onClick={(event) => {
                      event.preventDefault();
                      instructions.current?.openAt(instructionSection);
                    }}
                  >
                    {translate("see the instructions")}
                  </a>
                  {afterInstructions}
                </>
              )}
              {replacement && (
                <SettingsWarningSwitchLink
                  to={`/integrations/${replacement.type}/${replacement.shortName}`}
                >
                  <span aria-hidden="true">→</span>
                  <span>
                    {translate("Open {integration} settings", {
                      integration: translate(replacement.nameWithVersion),
                    })}
                  </span>
                </SettingsWarningSwitchLink>
              )}
            </div>,
          )}

        <StringInput
          property={{
            handle: "name",
            label: "Name",
            required: true,
            instructions: translate(
              "What this integration will be called in the CP.",
            ),
            type: PropertyType.String,
          }}
          updateValue={(value) => {
            setValues((prev) => ({
              ...prev,
              name: value,
              handle: generateHandle(value, {
                transliterate: true,
                camelize: true,
              }),
            }));
          }}
          value={values.name}
          errors={errors?.handle}
          autoFocus={
            data.supported &&
            !new URLSearchParams(window.location.search).has("ffFocus")
          }
        />

        <hr />

        <EditorInputs
          key={`${data.type.class}-${data.id ?? "new"}`}
          integration={data}
          values={values}
          errors={errors}
          onUpdate={(key, value) => {
            setValues((prev) => ({
              ...prev,
              metadata: {
                ...prev.metadata,
                [key]: value,
              },
            }));
          }}
        />
      </EditorWrapper>

      {canManage && (
        <ActionsWrapper className="freeform-form-footer">
          <button
            type="button"
            className={classes("btn", data.supported ? "submit" : "disabled")}
            onClick={saveHandler}
            disabled={!data.supported || isMutating}
          >
            <LoadingText
              loading={isMutating}
              loadingText={translate("Saving")}
              spinner
            >
              {translate("Save")}
            </LoadingText>
          </button>
        </ActionsWrapper>
      )}
    </EditorContainer>
  );
};
