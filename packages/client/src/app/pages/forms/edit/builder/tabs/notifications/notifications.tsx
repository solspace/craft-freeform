import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { notificationBodyEditorQuery } from "@components/form-controls/control-types/namespaced/notifications/notification-template/modal/inputs/html-body/html-body.loader";
import config, { TemplateMethod } from "@config/freeform/freeform.config";
import { notificationSelectors } from "@editor/store/slices/notifications/notifications.selectors";
import {
  formNotificationTemplatesQuery,
  notificationTemplatesQuery,
} from "@ff-client/queries/notifications";
import translate from "@ff-client/utils/translations";
import { useQueryClient } from "@tanstack/react-query";
import type React from "react";
import { useEffect } from "react";
import { useSelector } from "react-redux";
import { Outlet, useParams, useResolvedPath } from "react-router-dom";
import { NotificationsWrapper } from "./notifications.styles";
import { List } from "./sidebar/list";

export const Notifications: React.FC = () => {
  const currentPath = useResolvedPath("");
  const queryClient = useQueryClient();
  const { formId } = useParams();
  const hasNotifications = useSelector(
    (state: Parameters<typeof notificationSelectors.all>[0]) =>
      notificationSelectors.all(state)?.length > 0,
  );

  useEffect(() => {
    // Load the body editor alongside notification metadata, after the user
    // enters Notifications. Forms and Layout do not need TinyMCE.
    void queryClient.prefetchQuery(notificationBodyEditorQuery);
  }, [queryClient]);

  useEffect(() => {
    if (!hasNotifications || !formId) return;

    void queryClient.prefetchQuery(notificationTemplatesQuery);
    if (config.templates.method !== TemplateMethod.Global) {
      void queryClient.prefetchQuery(
        formNotificationTemplatesQuery(Number(formId)),
      );
    }
  }, [formId, hasNotifications, queryClient]);

  return (
    <NotificationsWrapper>
      <Breadcrumb
        id="notifications"
        label={translate("Notifications")}
        url={currentPath.pathname}
      />
      <List />
      <Outlet />
    </NotificationsWrapper>
  );
};
