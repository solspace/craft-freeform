import { QKIntegrations } from "@ff-client/queries/integrations";
import { useQuery } from "@tanstack/react-query";
import axios from "axios";

type ProviderUpdate = {
  id: string;
  date: string;
  provider: string;
  title: string;
  impact: "affected" | "conditional" | "unaffected" | "reviewing";
  summary: string;
};

type Response = {
  archive: string;
  enabled: boolean;
  updates: ProviderUpdate[] | null;
};

export const useProviderUpdates = () =>
  useQuery({
    queryKey: [...QKIntegrations.all, "provider-updates"],
    queryFn: ({ signal }) =>
      axios
        .get<Response>("/api/integrations/provider-updates", { signal })
        .then((response) => response.data),
    staleTime: 15 * 60_000,
    retry: false,
  });
