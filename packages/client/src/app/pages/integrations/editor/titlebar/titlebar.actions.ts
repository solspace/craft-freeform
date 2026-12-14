import type { AuthorizationMode, AuthState } from "../../integration.types";

type ConnectionAction =
  | {
      type: "authorize";
      label: "Authorize" | "Reconnect" | "Verify credentials";
    }
  | { type: "check"; label: "Check connection" | "Retry check" };

export const connectionActions = (
  status: AuthState,
  mode: AuthorizationMode,
  authorizationRequired = false,
): ConnectionAction[] => {
  const authorization: ConnectionAction = {
    type: "authorize",
    label:
      mode === "credentials"
        ? "Verify credentials"
        : mode === "oauth" &&
            (status !== "unauthorized" || authorizationRequired)
          ? "Reconnect"
          : "Authorize",
  };

  switch (status) {
    case "authorized":
      return [
        { type: "check", label: "Check connection" },
        ...(mode === "credentials" ? [] : [authorization]),
      ];
    case "unauthorized":
      return [authorization];
    case "error":
      if (authorizationRequired) return [authorization];
      return [
        { type: "check", label: "Retry check" },
        ...(mode === "credentials" ? [] : [authorization]),
      ];
    case "pending":
      return [];
  }
};

export type AuthWindowFailure =
  | { status: "error"; message?: string }
  | { status: "blocked" | "closed" };

type AuthWindow = (
  id: number,
  onSuccess: () => void,
  onFailure: (failure: AuthWindowFailure) => void,
) => () => void;

export const showAuthWindow: AuthWindow = (id, onSuccess, onFailure) => {
  const url = Craft.getCpUrl(`freeform/integrations/${id}/authorize`);
  const width = 600;
  const height = 700;

  const left = window.screenX + (window.outerWidth - width) / 2;
  const top = window.screenY + (window.outerHeight - height) / 2;

  const options = {
    width,
    height,
    top,
    left,
    toolbar: 0,
    menubar: 0,
  } as const;

  const optionsString = Object.entries(options)
    .map(([key, value]) => `${key}=${value}`)
    .join(",");

  const popup = window.open(url, "OAuthFlow", optionsString);

  if (!popup) {
    onFailure({ status: "blocked" });
    return () => {};
  }

  const cleanup = (): void => {
    window.removeEventListener("message", listener);
    window.clearInterval(closedCheck);
  };

  const listener = (
    event: MessageEvent<{
      type?: unknown;
      status?: unknown;
      message?: unknown;
    }>,
  ): void => {
    if (event.origin !== window.location.origin || event.source !== popup) {
      return;
    }

    const result = event.data;
    if (
      result?.type !== "oauth2" ||
      (result.status !== "success" && result.status !== "error")
    ) {
      return;
    }

    cleanup();
    if (result.status === "success") {
      onSuccess();
    } else {
      const message =
        typeof result.message === "string" ? result.message.trim() : undefined;
      onFailure({ status: "error", message });
    }
    popup.close();
  };

  window.addEventListener("message", listener);
  const closedCheck = window.setInterval(() => {
    if (popup.closed) {
      cleanup();
      onFailure({ status: "closed" });
    }
  }, 500);

  return () => {
    cleanup();
    popup.close();
  };
};
