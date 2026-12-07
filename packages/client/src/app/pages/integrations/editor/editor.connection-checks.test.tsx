import { QKIntegrations } from "@ff-client/queries/integrations";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import axios from "axios";
import { act } from "react";
import { createRoot } from "react-dom/client";
import { MemoryRouter } from "react-router-dom";
import { expect, it, vi } from "vitest";
import { ConnectionChecks } from "./editor.connection-checks";

it("checks established connections in batches, then refreshes the saved statuses", async () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const requests = Array.from({ length: 4 }, () =>
    Promise.withResolvers<{ data: { status: string } }>(),
  );
  const get = vi.spyOn(axios, "get");
  for (const request of requests)
    get.mockImplementationOnce(() => request.promise);

  const client = new QueryClient();
  const refresh = vi.spyOn(client, "invalidateQueries");
  const container = document.createElement("div");
  const root = createRoot(container);
  const connections = Array.from({ length: 5 }, (_, index) => ({
    id: String(index + 1),
    name: `Integration ${index + 1}`,
    path: `/integrations/${index + 1}`,
    connectionEstablished: index < 4,
  }));

  try {
    await act(async () => {
      root.render(
        <QueryClientProvider client={client}>
          <MemoryRouter>
            <ConnectionChecks connections={connections} canManage />
          </MemoryRouter>
        </QueryClientProvider>,
      );
    });
    const button = container.querySelector("button");
    expect(button?.textContent).toBe("Check All");
    expect(container.textContent).toContain("Connect first");
    await act(async () => {
      button?.click();
      await new Promise((resolve) => setTimeout(resolve, 0));
    });

    expect(button?.disabled).toBe(true);
    expect(get.mock.calls.map(([url]) => url)).toEqual([
      "/api/integrations/1/status",
      "/api/integrations/2/status",
      "/api/integrations/3/status",
    ]);
    expect(refresh).not.toHaveBeenCalled();

    await act(async () => {
      requests[0].resolve({ data: { status: "authorized" } });
      requests[1].reject(new Error("Timed out"));
      requests[2].resolve({ data: { status: "error" } });
      await new Promise((resolve) => setTimeout(resolve, 0));
    });

    expect(get).toHaveBeenCalledTimes(4);
    expect(get).toHaveBeenLastCalledWith("/api/integrations/4/status", {
      timeout: 30_000,
    });
    expect(container.textContent).toContain("3 of 4 checks finished");
    const progress = container.querySelector("progress");
    expect(progress?.getAttribute("aria-label")).toBe("Connection checks");
    expect(progress?.value).toBe(3);
    expect(progress?.max).toBe(4);

    await act(async () => {
      requests[3].resolve({ data: { status: "authorized" } });
      await new Promise((resolve) => setTimeout(resolve, 0));
    });

    expect(refresh).toHaveBeenCalledTimes(1);
    expect(refresh).toHaveBeenCalledWith(
      { queryKey: QKIntegrations.navigation },
      { throwOnError: true },
    );
    expect(button?.disabled).toBe(false);
  } finally {
    act(() => root.unmount());
    client.clear();
    get.mockRestore();
    vi.unstubAllGlobals();
  }
});
