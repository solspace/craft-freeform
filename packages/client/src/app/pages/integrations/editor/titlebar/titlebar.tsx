import { RemoveButton } from "@components/elements/remove-button/remove";
import SpinnerIcon from "@components/loaders/spinner";
import config from "@config/freeform/freeform.config";
import { QKIntegrations } from "@ff-client/queries/integrations";
import classes from "@ff-client/utils/classes";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import CheckmarkIcon from "@ff-icons/actions/checkmark";
import CloseIcon from "@ff-icons/actions/delete";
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
import IconFavorite from "./icon.favorite";
import IconRefresh from "./icon.refresh";
import IconShield from "./icon.shield";
import { connectionActions, showAuthWindow } from "./titlebar.actions";
import { connectionErrorMessage } from "./titlebar.error";
import { type AuthCheckResponse, useAuthCheck } from "./titlebar.queries";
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
  useImperativeHandle(
    instructionsRef,
    () => ({
      openAt: (section) => setReadme({ active: true, section }),
    }),
    [],
  );
  const authCleanup = useRef<() => void>(() => {});
  // biome-ignore lint/correctness/useExhaustiveDependencies: Switching integrations must cancel the previous authorization attempt.
  useEffect(() => () => authCleanup.current(), [integration.id]);

  const { toggleFavorite, hasFavorite } = useTitlebarFavorites();
  const { data, isError, isFetching, refetch } = useAuthCheck(integration);

  const status = isError ? "error" : (data?.status ?? "pending");
  const state = isFetching ? "pending" : status;
  const StatusIcon = statusIcons[state];
  const errors = isFetching ? [] : (data?.errors ?? []);
  const actions = connectionActions(
    status,
    integration.authorizationMode ?? "provider",
    data?.authorizationRequired,
  );

  const authorize = (id: number): void => {
    authCleanup.current();
    authCleanup.current = showAuthWindow(id, refetch, () => {
      const message = translate(
        "Authorization could not be completed. Check the integration settings and the Freeform integration log, then try again.",
      );
      queryClient.setQueryData<AuthCheckResponse>(
        QKIntegrations.authCheck(id),
        {
          status: status === "unauthorized" ? "unauthorized" : "error",
          authorizationRequired:
            data?.authorizationRequired || status === "authorized",
          errors: [message],
        },
      );
      notifications.error(message);
    });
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
              <IconFavorite />
            </FavoriteButton>
          </Identity>
          {showSaved && (
            <Indicator data-state="saved">
              <CheckmarkIcon />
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
                          void refetch();
                        } else if (integration.id) {
                          authorize(integration.id);
                        }
                      }}
                    >
                      <span aria-hidden="true">
                        {type === "check" ? <IconRefresh /> : <IconShield />}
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
                  <i className="fa-solid fa-plus" />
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
              <li key={index}>
                {connectionErrorMessage(error) ||
                  translate("The provider returned an unexpected response.")}
              </li>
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
  authorized: CheckmarkIcon,
  unauthorized: Dot,
  pending: SpinnerIcon,
  error: CloseIcon,
} satisfies Record<AuthState, ElementType>;

const messages: Record<AuthState, string> = {
  authorized: translate("Authorized"),
  unauthorized: translate("Unauthorized"),
  pending: translate("Checking..."),
  error: translate("Error"),
};
