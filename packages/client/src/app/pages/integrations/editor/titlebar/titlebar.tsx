import { RemoveButton } from "@components/elements/remove-button/remove";
import config from "@config/freeform/freeform.config";
import { QKIntegrations } from "@ff-client/queries/integrations";
import classes from "@ff-client/utils/classes";
import { notifications } from "@ff-client/utils/notifications";
import translate from "@ff-client/utils/translations";
import ExclamationIcon from "@ff-icons/actions/exclamation";
import { useQueryClient } from "@tanstack/react-query";
import axios from "axios";
import DOMPurify from "dompurify";
import type { FC, Ref } from "react";
import { useEffect, useImperativeHandle, useRef, useState } from "react";
import { useNavigate } from "react-router-dom";

import type { AuthState, Integration } from "../../integration.types";
import { integrationLabel } from "../../integration-label";
import { useTitlebarFavorites } from "../../titlebar-favorites";
import { Readme, type ReadmeState } from "../readme/readme";
import {
  FormMonitorTitlebarActions,
  isFormMonitor,
} from "./form-monitor/titlebar.actions";
import IconFavorite from "./icon.favorite";
import IconInfo from "./icon.info";
import IconRefresh from "./icon.refresh";
import IconShield from "./icon.shield";
import { showAuthWindow } from "./titlebar.actions";
import { connectionErrorMessage } from "./titlebar.error";
import { type AuthCheckResponse, useAuthCheck } from "./titlebar.queries";
import {
  Action,
  Actions,
  AuthChecker,
  Dot,
  ErrorBanner,
  FavoriteButton,
  Icon,
  Indicator,
  MessageBox,
  RemoveButtonWrapper,
  Title,
  VersionString,
} from "./titlebar.styles.ts";

export type TitlebarInstructions = {
  openAt: (section: string) => void;
};

type Props = {
  integration: Integration;
  instructionsRef: Ref<TitlebarInstructions>;
};

const showAuth: Array<AuthState> = ["authorized", "unauthorized", "error"];
const showRefresh: Array<AuthState> = ["authorized", "error"];

export const Titlebar: FC<Props> = ({ integration, instructionsRef }) => {
  const queryClient = useQueryClient();
  const navigate = useNavigate();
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
  const { data, isFetching, refetch } = useAuthCheck(integration);

  const state = isFetching ? "pending" : (data?.status ?? "pending");
  const errors = isFetching ? [] : (data?.errors ?? []);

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
  const showAuthChecker =
    canManage &&
    integration.id &&
    integration.supported &&
    integration.implements.includes("apiIntegration");

  return (
    <>
      <Title>
        <Icon
          dangerouslySetInnerHTML={{
            __html: DOMPurify.sanitize(integration.type.iconSvg),
          }}
        />
        <span>
          {integrationLabel(
            integration.name || integration.type.name,
            integration.type.shortName,
          )}
        </span>

        {integration.type.version && (
          <VersionString>{integration.type.version}</VersionString>
        )}

        <FavoriteButton
          type="button"
          className={classes(isFavorite && "active")}
          onClick={() => toggleFavorite(integration.type)}
          title={translate("Favorite")}
        >
          <IconFavorite />
        </FavoriteButton>

        {showAuthChecker && (
          <AuthChecker>
            <Indicator className={state}>
              <Dot />
              <MessageBox>{messages[state]}</MessageBox>
            </Indicator>
            <Actions>
              {showRefresh.includes(state) && (
                <Action className="btn small" onClick={() => refetch()}>
                  <IconRefresh />
                </Action>
              )}

              {showAuth.includes(state) && (
                <Action
                  className="btn small"
                  onClick={() => {
                    authCleanup.current();
                    authCleanup.current = showAuthWindow(
                      integration.id,
                      refetch,
                      () => {
                        const message = translate(
                          "Authorization could not be completed. Check the integration settings and the Freeform integration log, then try again.",
                        );
                        queryClient.setQueryData<AuthCheckResponse>(
                          QKIntegrations.authCheck(integration.id),
                          { status: "error", errors: [message] },
                        );
                        notifications.error(message);
                      },
                    );
                  }}
                >
                  <IconShield />
                  <span>{translate("Authorize")}</span>
                </Action>
              )}
            </Actions>
          </AuthChecker>
        )}

        {hasReadme && (
          <Actions>
            <Action
              className="btn small info-button"
              onClick={() => setReadme(({ active }) => ({ active: !active }))}
            >
              <IconInfo />
              <span>{translate("Show Instructions")}</span>
            </Action>
          </Actions>
        )}

        {canManage &&
          integration.enabled &&
          formMonitor &&
          state === "authorized" && (
            <Actions>
              <FormMonitorTitlebarActions />
            </Actions>
          )}

        {canRemove && (
          <RemoveButtonWrapper>
            <RemoveButton active={true} onClick={onDelete} />
          </RemoveButtonWrapper>
        )}
      </Title>

      {errors.length > 0 && (
        <ErrorBanner role="status">
          <ExclamationIcon aria-hidden="true" />
          <div>
            <strong>{translate("Connection error")}</strong>
            <ul>
              {errors.map((error, index) => (
                <li key={index}>
                  {connectionErrorMessage(error) ||
                    translate("The provider returned an unexpected response.")}
                </li>
              ))}
            </ul>
          </div>
        </ErrorBanner>
      )}

      <Readme state={readme} content={integration.type.readmeContent} />
    </>
  );
};

const messages: Record<AuthState, string> = {
  authorized: translate("Authorized"),
  unauthorized: translate("Unauthorized"),
  pending: translate("Checking..."),
  error: translate("Error"),
};
