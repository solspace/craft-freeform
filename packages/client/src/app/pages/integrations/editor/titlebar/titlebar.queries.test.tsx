import { QKIntegrations } from "@ff-client/queries/integrations";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { act } from "react";
import { createRoot } from "react-dom/client";
import { expect, it, vi } from "vitest";

import { useConnectionErrors } from "./titlebar.queries";

it("shows a remembered connection error until a fresh check clears it", async () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const queryFn = vi.fn();
  const client = new QueryClient({ defaultOptions: { queries: { queryFn } } });
  const container = document.createElement("div");
  const root = createRoot(container);
  const Status = ({
    navigationUpdatedAt = 0,
  }: {
    navigationUpdatedAt?: number;
  }) =>
    useConnectionErrors(
      [
        { id: "12" },
        {
          id: "34",
          hasConnectionError: true,
          connectionErrorSummary: "Invalid API Key.",
        },
      ],
      navigationUpdatedAt,
    )
      .map(
        ({ id, connectionErrorSummary }) => `${id}: ${connectionErrorSummary}`,
      )
      .join(",");

  try {
    await act(async () => {
      root.render(
        <QueryClientProvider client={client}>
          <Status />
        </QueryClientProvider>,
      );
    });
    expect(container.textContent).toBe("34: Invalid API Key.");

    await act(async () => {
      client.setQueryData(QKIntegrations.authCheck(12), {
        status: "authorized",
        errors: null,
      });
      client.setQueryData(QKIntegrations.authCheck(34), {
        status: "pending",
        errors: null,
      });
      await new Promise((resolve) => setTimeout(resolve, 0));
    });
    expect(container.textContent).toBe("34: Invalid API Key.");

    await act(async () => {
      client.setQueryData(QKIntegrations.authCheck(34), {
        status: "error",
        errors: null,
        connectionErrorSummary: "Access denied.",
      });
      await new Promise((resolve) => setTimeout(resolve, 0));
    });
    expect(container.textContent).toBe("34: Access denied.");

    await act(async () => {
      client.setQueryData(QKIntegrations.authCheck(34), {
        status: "authorized",
        errors: null,
      });
      await new Promise((resolve) => setTimeout(resolve, 0));
    });
    expect(container.textContent).toBe("");

    await act(async () => {
      root.render(
        <QueryClientProvider client={client}>
          <Status navigationUpdatedAt={Date.now() + 1_000} />
        </QueryClientProvider>,
      );
    });
    expect(container.textContent).toBe("34: Invalid API Key.");
    expect(queryFn).not.toHaveBeenCalled();
  } finally {
    act(() => root.unmount());
    client.clear();
    vi.unstubAllGlobals();
  }
});
