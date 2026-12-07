import { QKIntegrations } from "@ff-client/queries/integrations";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import axios from "axios";
import { act } from "react";
import { createRoot } from "react-dom/client";
import { expect, it, vi } from "vitest";
import type { Integration } from "../../integration.types";
import { useAuthCheck } from "./titlebar.queries";

it("refreshes saved navigation status after a fresh connection check", async () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const client = new QueryClient();
  const invalidate = vi.spyOn(client, "invalidateQueries");
  const request = vi.spyOn(axios, "get").mockResolvedValue({
    data: { status: "authorized", errors: null },
  });
  const root = createRoot(document.createElement("div"));
  const integration = { id: 12, implements: ["apiIntegration"] } as Integration;
  const Status = () => useAuthCheck(integration).data?.status;

  try {
    await act(async () => {
      root.render(
        <QueryClientProvider client={client}>
          <Status />
        </QueryClientProvider>,
      );
    });
    expect(request).toHaveBeenCalledWith(
      "/api/integrations/12/status",
      undefined,
    );
    expect(invalidate).toHaveBeenCalledWith({
      queryKey: QKIntegrations.navigation,
    });
  } finally {
    act(() => root.unmount());
    client.clear();
    request.mockRestore();
    vi.unstubAllGlobals();
  }
});
