import config from "@config/freeform/freeform.config";
import { integrationLabel } from "./integration-label";
import { useIntegrationStatus } from "./integration-status.queries";
import { useIntegrationNavigation } from "./sidebar/sidebar.queries";

export const useIntegrationOverview = () => {
  const notices = useIntegrationStatus();
  const navigation = useIntegrationNavigation();
  const canManage = config.permissions.integrations === "manage";
  const instances = (navigation.data ?? []).flatMap(({ entries }) =>
    entries.flatMap(({ instances, type }) => {
      if (
        type.editions.length &&
        !type.editions.includes(config.editions.edition)
      ) {
        return [];
      }

      return instances.map((instance) => ({
        ...instance,
        name: integrationLabel(instance.name || type.name, type.shortName),
        path: `/integrations/${type.type}/${type.shortName}/${instance.id}`,
        iconSvg: type.iconSvg,
      }));
    }),
  );
  const connectionErrors = instances.filter(
    ({ hasConnectionError }) => hasConnectionError,
  );
  const errors = canManage ? connectionErrors : [];
  const awaitingChecks = instances.filter(
    ({ connectionCheckStatus }) => connectionCheckStatus === "awaiting",
  );
  const savedNotices = notices.data?.saved ?? [];
  const needsAttention = savedNotices.filter(
    ({ status }) => status === "retired" || status === "unavailable",
  );
  const upcoming = savedNotices.filter(
    ({ status }) => status === "retiring" || status === "upgrade",
  );
  const hasAttention = errors.length > 0 || needsAttention.length > 0;
  const isPending = notices.isPending || (canManage && navigation.isPending);
  const isError = notices.isError || (canManage && navigation.isError);
  const statusKnown = !isPending && !isError;
  const attentionIds = new Set(
    [...errors, ...needsAttention].map(({ id }) => Number(id)),
  );
  const upcomingIds = new Set(upcoming.map(({ id }) => id));
  return {
    navigation,
    notices,
    canManage,
    instances,
    connectionErrors,
    errors,
    awaitingChecks,
    needsAttention,
    upcoming,
    hasAttention,
    isPending,
    isError,
    statusKnown,
    attentionIds,
    upcomingIds,
  };
};
