import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { useAppSelector } from "@editor/store";
import {
  type FormStatsDays,
  useQueryFormSettings,
  useQueryFormStats,
  useQueryFormUsage,
} from "@ff-client/queries/forms";
import { useQueryNotificationTypes } from "@ff-client/queries/notifications";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { lazy, Suspense, useState } from "react";
import { useParams, useResolvedPath } from "react-router-dom";

import { FieldComponent } from "./field-component";
import { TAB_EMBED, TAB_USAGE } from "./settings";
import {
  FormSettingsContainer,
  SectionContainer,
  SectionHeader,
} from "./settings.editor.styles";
import { FormEmbed } from "./settings.embed";

const FormUsage = lazy(() =>
  import("./settings.usage").then((module) => ({ default: module.FormUsage })),
);

const UsageSettings = () => {
  const formId = useAppSelector((state) => state.form.id);
  const [chartDays, setChartDays] = useState<FormStatsDays>(90);
  const stats = useQueryFormStats(formId, chartDays);
  const usage = useQueryFormUsage();
  const { data: notificationTypes } = useQueryNotificationTypes();

  return (
    <Suspense
      fallback={
        <FormSettingsContainer>
          <SectionHeader>{translate("Usage & Stats")}</SectionHeader>
          <p role="status">{translate("Loading statistics…")}</p>
        </FormSettingsContainer>
      }
    >
      <FormUsage
        chartDays={chartDays}
        setChartDays={setChartDays}
        stats={stats}
        usage={usage}
        notificationTypes={notificationTypes}
      />
    </Suspense>
  );
};

export const SettingsEditor: React.FC = () => {
  const { sectionHandle } = useParams();
  const currentPath = useResolvedPath("");

  const { data } = useQueryFormSettings();
  if (!data) {
    return null;
  }

  const selectedSection = data
    .flatMap((namespace) => namespace.sections)
    .find((section) => section.handle === sectionHandle);

  if (!selectedSection) {
    if (sectionHandle === TAB_EMBED) {
      return <FormEmbed />;
    }

    if (sectionHandle === TAB_USAGE) {
      return <UsageSettings />;
    }

    return null;
  }

  return (
    <FormSettingsContainer>
      <Breadcrumb
        id="sub-settings"
        label={selectedSection.label}
        url={currentPath.pathname}
      />
      <SectionHeader>{translate(selectedSection.label)}</SectionHeader>

      <SectionContainer>
        {data.flatMap((namespace) =>
          namespace.properties
            .filter(
              (property) =>
                property.section === selectedSection.handle &&
                property.handle !== "allowHtmlEmbeds" &&
                property.visible,
            )
            .map((property) => (
              <FieldComponent
                key={`${namespace.handle}.${property.handle}`}
                definition={namespace}
                property={property}
              />
            )),
        )}
      </SectionContainer>
    </FormSettingsContainer>
  );
};
