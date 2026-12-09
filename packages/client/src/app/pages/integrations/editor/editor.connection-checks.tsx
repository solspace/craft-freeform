import { QKIntegrations } from "@ff-client/queries/integrations";
import translate from "@ff-client/utils/translations";
import {
  useIsMutating,
  useMutation,
  useQueryClient,
} from "@tanstack/react-query";
import DOMPurify from "dompurify";
import type { FC } from "react";
import { useState } from "react";
import { Link } from "react-router-dom";
import { integrationLocale } from "../integration-deadline";
import { ConnectionChecksPanel } from "./editor.connection-checks.styles";
import { fetchConnectionCheck } from "./titlebar/titlebar.queries";

type Connection = {
  id: string;
  name: string;
  path: string;
  iconSvg?: string;
  connectionEstablished?: boolean;
};

const batchKey = [...QKIntegrations.all, "check-awaiting-connections"];
const batchSize = 3;

export const ConnectionChecks: FC<{
  connections: Connection[];
  canManage: boolean;
}> = ({ connections, canManage }) => {
  const queryClient = useQueryClient();
  const activeBatches = useIsMutating({ mutationKey: batchKey, exact: true });
  const [checked, setChecked] = useState(0);
  const checkAll = useMutation({
    mutationKey: batchKey,
    mutationFn: async (ids: number[]) => {
      for (let start = 0; start < ids.length; start += batchSize) {
        const batch = ids.slice(start, start + batchSize);
        await Promise.allSettled(
          batch.map((id) =>
            queryClient.fetchQuery({
              queryKey: QKIntegrations.authCheck(id),
              queryFn: () => fetchConnectionCheck(id, 30_000),
              retry: false,
            }),
          ),
        );
        setChecked(start + batch.length);
      }

      await queryClient.invalidateQueries(
        { queryKey: QKIntegrations.navigation },
        { throwOnError: true },
      );
    },
  });
  const isChecking = checkAll.isPending || activeBatches > 0;
  const ready = connections.filter(
    ({ connectionEstablished }) => connectionEstablished !== false,
  );
  const total = checkAll.variables?.length ?? 0;
  const displayCount = (count: number) =>
    count.toLocaleString(integrationLocale);

  if (
    !connections.length &&
    !isChecking &&
    !checkAll.isSuccess &&
    !checkAll.isError
  ) {
    return null;
  }

  return (
    <ConnectionChecksPanel aria-labelledby="integration-checks-heading">
      <header>
        <span className="ff-checks-icon" aria-hidden="true">
          <i
            className={`fa-solid ${connections.length ? "fa-clock" : "fa-circle-check"}`}
          />
        </span>
        <h3 id="integration-checks-heading">
          {connections.length
            ? translate("Awaiting check")
            : translate("Connection checks")}
          {connections.length > 0 && (
            <>
              {" "}
              <span className="ff-checks-count">
                {displayCount(connections.length)}
              </span>
            </>
          )}
        </h3>
        {canManage && (ready.length > 0 || isChecking) && (
          <button
            type="button"
            className="btn"
            disabled={isChecking}
            onClick={() => {
              if (
                queryClient.isMutating({ mutationKey: batchKey, exact: true })
              )
                return;
              setChecked(0);
              checkAll.mutate(ready.map(({ id }) => Number(id)));
            }}
          >
            <i className="fa-solid fa-rotate" aria-hidden="true" />
            {translate(isChecking ? "Checking connections…" : "Check All")}
          </button>
        )}
      </header>
      {isChecking && checkAll.isPending && (
        <div className="ff-checks-progress">
          <progress
            className="ff-scan-track"
            value={checked}
            max={total}
            aria-label={translate("Connection checks")}
          />
          <p role="status">
            <i className="fa-solid fa-circle-info" aria-hidden="true" />
            {translate("{done} of {total} checks finished", {
              done: displayCount(checked),
              total: displayCount(total),
            })}
          </p>
        </div>
      )}
      {checkAll.isSuccess && (
        <p role="status">
          {translate(
            ready.length
              ? "Some connections are still awaiting a check."
              : "Connection checks complete.",
          )}
        </p>
      )}
      {checkAll.isError && (
        <p role="status">
          {translate("Could not load all integration status information.")}
        </p>
      )}
      {connections.length > 0 && (
        <details>
          <summary>
            <i className="fa-solid fa-chevron-down" aria-hidden="true" />
            {translate("Show connections")}
          </summary>
          <ul>
            {connections.map(
              ({ id, name, path, iconSvg, connectionEstablished }) => (
                <li key={id}>
                  <Link to={path}>
                    {iconSvg ? (
                      <span
                        aria-hidden="true"
                        dangerouslySetInnerHTML={{
                          __html: DOMPurify.sanitize(iconSvg),
                        }}
                      />
                    ) : (
                      <i className="fa-solid fa-plug" aria-hidden="true" />
                    )}
                    {name}
                  </Link>
                  {connectionEstablished === false && (
                    <small>{translate("Connect first")}</small>
                  )}
                </li>
              ),
            )}
          </ul>
        </details>
      )}
    </ConnectionChecksPanel>
  );
};
