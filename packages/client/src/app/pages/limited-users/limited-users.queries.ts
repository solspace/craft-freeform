import type { UseMutationResult, UseQueryResult } from "@tanstack/react-query";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { AxiosResponse } from "axios";
import axios from "axios";

import type { DetailResponse, Item, ListResponse } from "./limited-users.types";

const QKLimitedUsers = {
  all: ["limited-users"],
  one: (id: string | number) => [...QKLimitedUsers.all, id],
} as const;

export const useLimitedUsersQuery = (): UseQueryResult<ListResponse> => {
  return useQuery<ListResponse>({
    queryKey: QKLimitedUsers.all,
    queryFn: () => axios.get(`/api/limited-users`).then((res) => res.data),
    staleTime: Infinity,
  });
};

export const useLimitedUsersSingleQuery = (
  id: string | number,
): UseQueryResult<DetailResponse> => {
  return useQuery<DetailResponse>({
    queryKey: QKLimitedUsers.one(id),
    queryFn: () =>
      axios.get(`/api/limited-users/${id}`).then((res) => res.data),
    staleTime: Infinity,
  });
};

type Payload = {
  name: string;
  description: string;
  items: Item[];
};

export const useLimitedUsersMutation = (
  id: string | number,
): UseMutationResult<AxiosResponse<{ id: string }>, unknown, Payload> => {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (payload: Payload) => {
      return axios.post(`/api/limited-users/${id}`, {
        name: payload.name,
        description: payload.description,
        items: payload.items,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: QKLimitedUsers.all });
    },
  });
};

export const useLimitedUsersDeleteMutation = (): UseMutationResult<
  number[],
  unknown,
  number[]
> => {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (ids) => {
      const failures: number[] = [];
      for (const id of ids) {
        try {
          await axios.delete(`/api/limited-users/${id}/delete`);
        } catch {
          failures.push(id);
        }
      }
      return failures;
    },
    onSuccess: (failures, ids) => {
      const deleted = new Set(ids.filter((id) => !failures.includes(id)));
      queryClient.setQueryData<ListResponse>(QKLimitedUsers.all, (profiles) =>
        profiles?.filter((profile) => !deleted.has(profile.id)),
      );
      if (deleted.size) {
        queryClient.invalidateQueries({ queryKey: QKLimitedUsers.all });
      }
    },
  });
};
