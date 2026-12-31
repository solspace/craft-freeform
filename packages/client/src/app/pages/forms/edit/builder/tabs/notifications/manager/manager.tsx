import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { Category } from "@components/form-controls/control-types/namespaced/notifications/notification-template/category/category";
import { useNotificationEditModal } from "@components/form-controls/control-types/namespaced/notifications/notification-template/modal/template.modal.hooks";
import { useNotificationTemplates } from "@components/form-controls/control-types/namespaced/notifications/notification-template/notification-template.hooks";
import { NotificationTemplateSelector } from "@components/form-controls/control-types/namespaced/notifications/notification-template/notification-template.styles";
import config, { TemplateMethod } from "@config/freeform/freeform.config";
import translate from "@ff-client/utils/translations";
import { type FC, useEffect, useRef } from "react";
import { useLocation, useResolvedPath } from "react-router-dom";

import {
  PropertyEditorWrapper,
  SettingsWrapper,
} from "../property-editor/property-editor.styles";

export const NotificationManager: FC = () => {
  const currentPath = useResolvedPath("");
  const openModal = useNotificationEditModal();
  const { templates } = useNotificationTemplates("");
  const location = useLocation();
  const openedFrom = useRef<string | null>(null);
  const params = new URLSearchParams(location.search);
  const templateId = params.get("ffTemplate");
  const focusField = params.get("ffFocus") ?? undefined;

  useEffect(() => {
    if (!templateId || openedFrom.current === location.key) return;
    const template = templates.form?.find(
      (item) => String(item.id) === templateId,
    );
    if (!template) return;

    openedFrom.current = location.key;
    openModal({ type: "form", id: template.id, focusField });
  }, [templateId, focusField, templates.form, location.key, openModal]);

  const {
    templates: { canCreate, method },
  } = config;

  const openModalFunction = (): void => {
    openModal({ type: "form" });
  };

  return (
    <PropertyEditorWrapper>
      <Breadcrumb
        id="notification-manager"
        label={translate("Manager")}
        url={currentPath.pathname}
      />

      <SettingsWrapper>
        <h2>{translate("Notification Manager")}</h2>

        <NotificationTemplateSelector>
          <Category
            value=""
            title={translate("Form Templates")}
            templates={templates.form}
            openEditOnClick
            onClick={() => {}}
            canCreate={canCreate && method !== TemplateMethod.Global}
            onCreate={openModalFunction}
          />
        </NotificationTemplateSelector>
      </SettingsWrapper>
    </PropertyEditorWrapper>
  );
};
