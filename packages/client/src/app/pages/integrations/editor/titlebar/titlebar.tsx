import { RemoveButton } from "@components/elements/remove-button/remove";
import SpinnerIcon from "@components/loaders/spinner";
import config from "@config/freeform/freeform.config";
import { Icon as InlineIcon } from "@ff-client/assets/icons/icon";
import { QKIntegrations } from "@ff-client/queries/integrations";
import classes from "@ff-client/utils/classes";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import { useQueryClient } from "@tanstack/react-query";
import axios from "axios";
import DOMPurify from "dompurify";
import type { ElementType, FC, Ref } from "react";
import {
  createElement,
  useEffect,
  useId,
  useImperativeHandle,
  useRef,
  useState,
} from "react";
import { useNavigate } from "react-router-dom";

import type { AuthState, Integration } from "../../integration.types";
import { integrationLabel } from "../../integration-label";
import { useTitlebarFavorites } from "../../titlebar-favorites";
import { Readme, type ReadmeState } from "../readme/readme";
import {
  FormMonitorTitlebarActions,
  isFormMonitor,
} from "./form-monitor/titlebar.actions";
import IconBook from "./icon.book";
import IconRefresh from "./icon.refresh";
import IconShield from "./icon.shield";
import {
  type AuthWindowFailure,
  connectionActions,
  showAuthWindow,
} from "./titlebar.actions";
import { connectionErrorMessage } from "./titlebar.error";
import { useAuthCheck } from "./titlebar.queries";
import {
  Action,
  Actions,
  AuthChecker,
  Dot,
  ErrorMessages,
  FavoriteButton,
  Icon,
  Identity,
  IdentityLabel,
  Indicator,
  MessageBox,
  RemoveButtonWrapper,
  Title,
  TitleContent,
  TitleUtilities,
  VersionString,
} from "./titlebar.styles.ts";

export type TitlebarInstructions = {
  openAt: (section: string) => void;
};

type Props = {
  integration: Integration;
  instructionsRef: Ref<TitlebarInstructions>;
  addUrl?: string;
};

export const Titlebar: FC<Props> = ({
  integration,
  instructionsRef,
  addUrl,
}) => {
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const instructionsId = useId();
  const [readme, setReadme] = useState<ReadmeState>({ active: false });
  const [authFailure, setAuthFailure] = useState<AuthWindowFailure>();
  useImperativeHandle(
    instructionsRef,
    () => ({
      openAt: (section) => setReadme({ active: true, section }),
    }),
    [],
  );
  const authCleanup = useRef<() => void>(() => {});
  useEffect(() => () => authCleanup.current(), []);

  const { toggleFavorite, hasFavorite } = useTitlebarFavorites();
  const { data, isError, isFetching, refetch } = useAuthCheck(integration);

  const connectionStatus = isError ? "error" : (data?.status ?? "pending");
  const authorizationFailed = authFailure?.status === "error";
  const status =
    authorizationFailed && connectionStatus !== "unauthorized"
      ? "error"
      : connectionStatus;
  const state = isFetching ? "pending" : status;
  const StatusIcon = statusIcons[state];
  const authMessage = authorizationFailed ? authFailure.message : undefined;
  const connectionErrors = isFetching ? [] : (data?.errors ?? []);
  const errors = authFailure
    ? [authMessage || authFailureMessages[authFailure.status]]
    : connectionErrors.map(
        (error) =>
          connectionErrorMessage(error) ||
          translate("The provider returned an unexpected response."),
      );
  const actions = connectionActions(
    status,
    integration.authorizationMode ?? "provider",
    data?.authorizationRequired ||
      (authorizationFailed && connectionStatus === "authorized"),
  );

  const authorize = (id: number): void => {
    authCleanup.current();
    setAuthFailure(undefined);
    authCleanup.current = showAuthWindow(id, refetch, setAuthFailure);
  };

  const onDelete = (): void => {
    if (
      confirm(translate("Are you sure you want to remove this integration?"))
    ) {
      axios.post(`/api/integrations/${integration.id}/delete`).then(() => {
        navigate("/integrations");
        queryClient.invalidateQueries({ queryKey: QKIntegrations.navigation });

        notifications.success(translate("Integration deleted successfully."));
      });
    }
  };

  const formMonitor = isFormMonitor({
    ...integration,
    id: String(integration.id),
  });

  const canManage = config.permissions.integrations === "manage";
  const canRemove = canManage && integration.id && integration.supported;

  const isFavorite = hasFavorite(integration.type);
  const hasReadme = !!integration.type.readmeContent;
  const hasConnectionCheck = integration.implements.includes("apiIntegration");
  const showAuthChecker =
    canManage && integration.id && integration.supported && hasConnectionCheck;
  const showSaved =
    integration.id && integration.supported && !hasConnectionCheck;

  return (
    <>
      <Title>
        <TitleContent>
          <Identity>
            <Icon
              dangerouslySetInnerHTML={{
                __html: DOMPurify.sanitize(integration.type.iconSvg),
              }}
            />
            <IdentityLabel>
              <span>
                {integrationLabel(
                  integration.name || integration.type.name,
                  integration.type.shortName,
                )}
              </span>

              {integration.type.version && (
                <VersionString>{integration.type.version}</VersionString>
              )}
            </IdentityLabel>

            <FavoriteButton
              type="button"
              className={classes(isFavorite && "active")}
              aria-pressed={isFavorite}
              onClick={() => toggleFavorite(integration.type)}
              title={translate("Favorite")}
            >
              <InlineIcon name="star" strokeWidth={1.65} />
            </FavoriteButton>
          </Identity>
          {showSaved && (
            <Indicator data-state="saved">
              <InlineIcon name="check" strokeWidth={1.85} />
              <MessageBox>{translate("Saved")}</MessageBox>
            </Indicator>
          )}
          {showAuthChecker && (
            <AuthChecker>
              <Indicator data-state={state} role="status">
                <StatusIcon aria-hidden="true" />
                <MessageBox>{messages[state]}</MessageBox>
              </Indicator>
              {actions.length > 0 && (
                <Actions>
                  {actions.map(({ type, label }, index) => (
                    <Action
                      key={type}
                      type="button"
                      className={classes(
                        "btn",
                        type === "check"
                          ? "outlined"
                          : index === 0
                            ? "submit"
                            : "quiet",
                      )}
                      aria-disabled={isFetching}
                      onClick={() => {
                        if (isFetching) return;
                        if (type === "check") {
                          setAuthFailure(undefined);
                          void refetch();
                        } else if (integration.id) {
                          authorize(integration.id);
                        }
                      }}
                    >
                      <span aria-hidden="true">
                        {type === "check" ? (
                          <IconRefresh strokeWidth={1.65} />
                        ) : (
                          <IconShield strokeWidth={1.65} />
                        )}
                      </span>
                      <span>{translate(label)}</span>
                    </Action>
                  ))}
                </Actions>
              )}
            </AuthChecker>
          )}
          {canManage &&
            integration.enabled &&
            formMonitor &&
            state === "authorized" && (
              <Actions>
                <FormMonitorTitlebarActions />
              </Actions>
            )}
        </TitleContent>
        {(addUrl || hasReadme || canRemove) && (
          <TitleUtilities>
            {addUrl && (
              <Action
                type="button"
                className="btn outlined"
                title={translate("Add new integration of the same type")}
                onClick={() => navigate(addUrl)}
              >
                <span aria-hidden="true">
                  <InlineIcon name="plus" />
                </span>
                <span>{translate("Add")}</span>
              </Action>
            )}
            {hasReadme && (
              <Action
                type="button"
                className="btn instructions"
                aria-expanded={readme.active}
                aria-controls={instructionsId}
                onClick={() => setReadme(({ active }) => ({ active: !active }))}
              >
                <span aria-hidden="true">
                  <IconBook />
                </span>
                <span>
                  {readme.active
                    ? translate("Hide Instructions")
                    : translate("Show Instructions")}
                </span>
              </Action>
            )}
            {canRemove && (
              <RemoveButtonWrapper>
                <RemoveButton active={true} onClick={onDelete} />
              </RemoveButtonWrapper>
            )}
          </TitleUtilities>
        )}
      </Title>

      {errors.length > 0 &&
        createElement(
          "craft-callout",
          {
            variant: "danger",
            label: translate("Connection error"),
            role: "status",
          },
          <ErrorMessages>
            {errors.map((error, index) => (
              <li key={index}>{error}</li>
            ))}
          </ErrorMessages>,
        )}

      <Readme
        id={instructionsId}
        state={readme}
        content={integration.type.readmeContent}
      />
    </>
  );
};

const statusIcons = {
  authorized: () => <InlineIcon name="check" strokeWidth={1.85} />,
  unauthorized: Dot,
  pending: SpinnerIcon,
  error: () => <InlineIcon name="close" strokeWidth={1.85} />,
} satisfies Record<AuthState, ElementType>;

const messages: Record<AuthState, string> = {
  authorized: translate("Authorized"),
  unauthorized: translate("Unauthorized"),
  pending: translate("Checking..."),
  error: translate("Error"),
};

const authFailureMessages: Record<AuthWindowFailure["status"], string> = {
  blocked: translate(
    "Your browser blocked the authorization window. Allow pop-ups for this site, then try again.",
  ),
  closed: translate(
    "The authorization window closed before the connection finished. Try connecting again.",
  ),
  error: translate(
    "Authorization could not be completed. Check the integration settings and the Freeform integration log, then try again.",
  ),
};
