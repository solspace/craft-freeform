import { QKIntegrations } from "@ff-client/queries/integrations";
import type { UseQueryResult } from "@tanstack/react-query";
import { useQuery } from "@tanstack/react-query";
import axios from "axios";

import type { TypeDefinition } from "../integration.types";

export type Entry = {
  type: TypeDefinition;
  instances: Instance[];
};

type Instance = {
  id: string;
  uid: string;
  name: string;
  handle: string;
  connectionCheckStatus?: "awaiting" | "authorized" | "error" | null;
  connectionEstablished?: boolean;
  hasConnectionError?: boolean;
  connectionErrorSummary?: string | null;
  connectionErrorSince?: number | null;
};

type Category = {
  title: string;
  handle: string;
  entries: Entry[];
};

type NavigationResponse = Category[];

export const useIntegrationNavigation =
  (): UseQueryResult<NavigationResponse> => {
    return useQuery<NavigationResponse>({
      queryKey: QKIntegrations.navigation,
      queryFn: () =>
        axios
          .get<NavigationResponse>("/api/integrations/navigation")
          .then((res) => res.data),
      gcTime: Infinity,
      staleTime: 30_000,
      refetchOnWindowFocus: "always",
      refetchInterval: 60_000,
    });
  };
