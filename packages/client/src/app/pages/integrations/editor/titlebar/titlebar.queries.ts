import { QKIntegrations } from "@ff-client/queries/integrations";
import type { UseQueryResult } from "@tanstack/react-query";
import { useQueries, useQuery } from "@tanstack/react-query";
import axios from "axios";

import type { AuthState, Integration } from "../../integration.types";

export type AuthCheckResponse = {
  status: AuthState;
  authorizationRequired?: boolean;
  errors: string[] | null;
  connectionErrorSummary?: string | null;
};

export const useAuthCheck = (
  integration: Integration,
): UseQueryResult<AuthCheckResponse> => {
  const { id } = integration;

  return useQuery<AuthCheckResponse>({
    queryKey: QKIntegrations.authCheck(id),
    enabled: !!id && integration.implements.includes("apiIntegration"),
    gcTime: Infinity,
    queryFn: async () =>
      axios
        .get(`/api/integrations/${id}/status`)
        .then((response) => response.data),
  });
};

export const useConnectionErrors = <
  Instance extends {
    id: string;
    hasConnectionError?: boolean;
    connectionErrorSummary?: string | null;
  },
>(
  instances: Instance[],
  navigationUpdatedAt = 0,
): Instance[] => {
  // The editor checks connections on demand. The sidebar observes those results
  // and uses the saved status until a new result arrives.
  const checks = useQueries({
    queries: instances.map(({ id }) => ({
      queryKey: QKIntegrations.authCheck(Number(id)),
      enabled: false,
      select: ({ status, connectionErrorSummary }: AuthCheckResponse) => ({
        status,
        connectionErrorSummary,
      }),
    })),
  });

  return instances.flatMap((instance, index) => {
    const check = checks[index]?.data;
    if (
      !check ||
      check.status === "pending" ||
      check.status === "unauthorized" ||
      checks[index].dataUpdatedAt < navigationUpdatedAt
    ) {
      return instance.hasConnectionError ? [instance] : [];
    }

    return check.status === "error"
      ? [{ ...instance, connectionErrorSummary: check.connectionErrorSummary }]
      : [];
  });
};
