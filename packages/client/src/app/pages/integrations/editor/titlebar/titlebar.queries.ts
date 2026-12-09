import { QKIntegrations } from "@ff-client/queries/integrations";
import type { UseQueryResult } from "@tanstack/react-query";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import axios from "axios";

import type { AuthState, Integration } from "../../integration.types";

export type AuthCheckResponse = {
  status: AuthState;
  authorizationRequired?: boolean;
  errors: string[] | null;
  connectionErrorSummary?: string | null;
};

export const fetchConnectionCheck = async (
  id: number,
  timeout?: number,
): Promise<AuthCheckResponse> => {
  const { data } = await axios.get<AuthCheckResponse>(
    `/api/integrations/${id}/status`,
    timeout ? { timeout } : undefined,
  );
  return data;
};

export const useAuthCheck = (
  integration: Integration,
): UseQueryResult<AuthCheckResponse> => {
  const { id } = integration;
  const queryClient = useQueryClient();

  return useQuery<AuthCheckResponse>({
    queryKey: QKIntegrations.authCheck(id),
    enabled: !!id && integration.implements.includes("apiIntegration"),
    gcTime: Infinity,
    queryFn: async () => {
      const data = await fetchConnectionCheck(id);
      void queryClient.invalidateQueries({
        queryKey: QKIntegrations.navigation,
      });

      return data;
    },
  });
};
