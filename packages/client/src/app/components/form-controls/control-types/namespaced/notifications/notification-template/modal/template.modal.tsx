import { ReviewField } from "@components/form-controls/review-field";
import { LoadingText } from "@components/loaders/loading-text/loading-text";
import { ModalFooter, ModalHeader } from "@components/modals/modal.styles";
import type { ModalContainerProps } from "@components/modals/modal.types";
import config from "@config/freeform/freeform.config";
import { useSiteContext } from "@ff-client/contexts/site/site.context";
import { QKNotifications } from "@ff-client/queries/notifications";
import type { APIError } from "@ff-client/types/api";
import type { GenericValue } from "@ff-client/types/properties";
import { objectHasAnyKey } from "@ff-client/utils/comparison";
import translate from "@ff-client/utils/translations";
import { useQueryClient } from "@tanstack/react-query";
import type React from "react";
import { createElement, useEffect, useId, useMemo, useState } from "react";
import { useParams } from "react-router-dom";

import { TemplatePreview } from "./inputs/preview/preview";
import { QKPreview } from "./inputs/preview/preview.queries";
import type { NotificationEditModalOptions } from "./template.modal.hooks";
import {
  QKNotificationTemplates,
  useNotificationTemplateMutation,
  useQueryNotificationTemplate,
} from "./template.modal.queries";
import {
  Container,
  ModalContent,
  Row,
  TabContent,
  TabList,
} from "./template.modal.styles";
import type { NotificationTabs } from "./template.modal.types";
import {
  configuration,
  type NotificationConfiguration,
} from "./template.modal.types";
import { TemplateStartingPoint } from "./template.starting-point";

const firstTab = configuration[0].name;

export type PushState = NotificationConfiguration & {
  formId?: number;
  site?: string;
};

export const EditNotificationModal: React.FC<
  ModalContainerProps<NotificationEditModalOptions>
> = ({ data, closeModal }) => {
  const { formId: routeFormId } = useParams();
  const formId = routeFormId ? Number(routeFormId) : undefined;
  const { current: currentSite } = useSiteContext();

  const id = data?.id;
  // const type = data?.type;

  const queryClient = useQueryClient();
  const { data: template, isLoading } = useQueryNotificationTemplate(
    formId,
    id,
    currentSite?.handle,
  );
  const mutation = useNotificationTemplateMutation(formId, currentSite?.handle);

  const [{ activeTab, visitedTabs }, setTabs] = useState(() => {
    const tab =
      configuration.find(({ rows }) =>
        rows.some((row) =>
          row.some((field) => field.handle === data?.focusField),
        ),
      )?.name ?? firstTab;
    return { activeTab: tab, visitedTabs: new Set<NotificationTabs>([tab]) };
  });
  const tabId = useId();
  const defaults = useMemo<PushState | undefined>(() => {
    if (!template) return undefined;
    const { samples: _samples, ...values } = template;
    return values;
  }, [template]);
  const [draft, setDraft] = useState<PushState>();
  const state = draft ?? defaults;
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  const selectTab = (name: NotificationTabs): void => {
    setTabs((previous) =>
      previous.activeTab === name
        ? previous
        : {
            activeTab: name,
            visitedTabs: previous.visitedTabs.has(name)
              ? previous.visitedTabs
              : new Set([...previous.visitedTabs, name]),
          },
    );
  };

  useEffect(() => {
    return () => {
      queryClient.removeQueries({ queryKey: QKPreview.preview });
    };
  }, [queryClient.removeQueries]);

  const handleSave = async (): Promise<void> => {
    await mutation.mutate(state, {
      onSuccess: (response: { id: string | number }) => {
        queryClient.invalidateQueries({
          queryKey: QKNotificationTemplates.one(
            formId,
            id,
            currentSite?.handle,
          ),
        });
        queryClient.invalidateQueries({
          queryKey: QKNotifications.templates(),
        });
        if (formId !== undefined) {
          queryClient.invalidateQueries({
            queryKey: QKNotifications.formTemplates(formId),
          });
        }

        closeModal();

        if (typeof data?.onSuccess === "function") {
          data.onSuccess(response.id);
        }
      },
      onError: (err: APIError) => {
        setErrors(err.errors.notification);
      },
    });
  };

  return (
    <Container>
      <ModalHeader>
        <h1>
          <LoadingText
            loadingText={translate("Loading...")}
            loading={isLoading}
            spinner
          >
            {state?.name || template?.name || translate("New Template")}
          </LoadingText>
        </h1>
      </ModalHeader>

      <TabList>
        {createElement(
          "craft-tabs",
          {
            label: translate("Notification template settings"),
            "sync-location-hash": "false",
            selectedIndex: configuration.findIndex(
              (tab) => tab.name === activeTab,
            ),
            "oncraft-tab-show": (event: Event) => {
              const index = (
                event.currentTarget as HTMLElement & { selectedIndex: number }
              ).selectedIndex;
              if (configuration[index]) selectTab(configuration[index].name);
            },
          },
          configuration.map((tab, index) =>
            createElement(
              "craft-tab",
              {
                key: tab.name,
                slot: "tab",
                controls: `${tabId}-panel-${index}`,
                className: objectHasAnyKey(
                  errors,
                  tab.rows.flatMap((row) => row.map((field) => field.handle)),
                )
                  ? "errors"
                  : undefined,
                onClick: () => selectTab(tab.name),
              },
              tab.name,
            ),
          ),
        )}
      </TabList>

      <ModalContent>
        {!id && data?.type === "form" && template && state && (
          <div hidden={activeTab !== firstTab}>
            <TemplateStartingPoint
              defaults={template}
              value={state}
              onChange={(fields) => {
                setDraft((previous) => ({
                  ...defaults,
                  ...previous,
                  ...fields,
                }));
                setErrors({});
              }}
            />
          </div>
        )}
        {configuration.map((tab, index) => (
          <TabContent
            key={tab.name}
            id={`${tabId}-panel-${index}`}
            hidden={tab.name !== activeTab}
          >
            {!isLoading &&
              state !== undefined &&
              visitedTabs.has(tab.name) &&
              tab.rows.map((row, index) => (
                <Row key={index}>
                  {row.map((field) => {
                    if ("minEdition" in field && field.minEdition) {
                      if (!config.editions.isAtLeast(field.minEdition)) {
                        return null;
                      }
                    }

                    let context: Record<string, unknown> | undefined;
                    if (field.type === TemplatePreview) {
                      context = {
                        ...state,
                        formId,
                        site: currentSite?.handle,
                      };
                    }

                    return (
                      <ReviewField
                        key={field.handle}
                        active={field.handle === data?.focusField}
                      >
                        <field.type
                          {...field}
                          context={context}
                          inView={tab.name === activeTab}
                          value={state?.[field.handle] || ""}
                          errors={errors?.[field.handle]}
                          onChange={(value: GenericValue) => {
                            if ("onChange" in field && field.onChange) {
                              value = field.onChange(value);
                            }

                            setDraft((previous) => {
                              const next = {
                                ...defaults,
                                ...previous,
                                [field.handle]: value,
                              };
                              return "updateState" in field && field.updateState
                                ? field.updateState(value, next)
                                : next;
                            });
                          }}
                        />
                      </ReviewField>
                    );
                  })}
                </Row>
              ))}
          </TabContent>
        ))}
      </ModalContent>

      <ModalFooter>
        <button type="button" className="btn cancel" onClick={closeModal}>
          {translate("Close")}
        </button>
        <button
          type="button"
          className="btn submit"
          onClick={handleSave}
          disabled={isLoading || !state || mutation.isPending}
        >
          <LoadingText
            loadingText={translate("Saving")}
            loading={mutation.isPending}
            spinner
          >
            {translate("Save")}
          </LoadingText>
        </button>
      </ModalFooter>
    </Container>
  );
};
