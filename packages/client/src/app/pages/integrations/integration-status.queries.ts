import { QKIntegrations } from "@ff-client/queries/integrations";
import { useQuery } from "@tanstack/react-query";
import axios from "axios";

export type ModelNotice = {
  status: "retired" | "retiring" | "unavailable";
  date?: string;
  replacement?: string | null;
  source?: string;
};

export type IntegrationNotice = Omit<ModelNotice, "status"> & {
  status: ModelNotice["status"] | "upgrade";
  id: number;
  name: string;
  provider: string;
  model?: string;
  path: string;
  replacementPath?: string;
  message: string;
  summary?: string;
};

type IntegrationStatusResponse = {
  registry: Record<string, Record<string, ModelNotice>>;
  saved: IntegrationNotice[];
};

export const useIntegrationStatus = () =>
  useQuery({
    queryKey: [...QKIntegrations.all, "status"],
    queryFn: ({ signal }) =>
      axios
        .get<IntegrationStatusResponse>(
          "/api/integrations/integration-status",
          {
            signal,
          },
        )
        .then((response) => response.data),
    retry: false,
    staleTime: 60_000,
  });

type IntegrationFormGroups = {
  configured: number[];
  attention: number[];
  upcoming: number[];
};
type IntegrationFormCounts = Record<keyof IntegrationFormGroups, number | null>;

export const useIntegrationFormCounts = (groups: IntegrationFormGroups) =>
  useQuery({
    queryKey: [...QKIntegrations.all, "affected-forms", groups],
    enabled: Object.values(groups).some((ids) => ids.length > 0),
    queryFn: ({ signal }) =>
      axios
        .post<IntegrationFormCounts>(
          "/api/integrations/affected-forms",
          groups,
          {
            signal,
          },
        )
        .then((response) => response.data),
    retry: false,
    staleTime: 60_000,
  });

export type AffectedForm = {
  id: number;
  name: string;
  site: string | null;
  integrations: number[];
};

export const useAffectedFormList = (integrationIds: number[]) =>
  useQuery({
    queryKey: [...QKIntegrations.all, "affected-form-list", integrationIds],
    enabled: integrationIds.length > 0,
    queryFn: ({ signal }) =>
      axios
        .post<{ forms: AffectedForm[] | null }>(
          "/api/integrations/affected-forms",
          { list: true, integrationIds },
          { signal },
        )
        .then((response) => response.data.forms),
    retry: false,
    staleTime: 60_000,
  });
