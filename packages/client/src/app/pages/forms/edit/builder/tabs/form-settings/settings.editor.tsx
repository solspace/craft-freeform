import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { useAppSelector } from "@editor/store";
import {
  type FormStatsDays,
  useQueryFormSettings,
  useQueryFormStats,
  useQueryFormUsage,
} from "@ff-client/queries/forms";
import { useQueryNotificationTypes } from "@ff-client/queries/notifications";
import type { FormSettingNamespace } from "@ff-client/types/forms";
import type { Section } from "@ff-client/types/properties";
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

  let selectedNamespace: FormSettingNamespace;
  let selectedSection: Section;
  data.forEach((namespace) => {
    namespace.sections.forEach((section) => {
      if (section.handle === sectionHandle) {
        selectedNamespace = namespace;
        selectedSection = section;
      }
    });
  });

  if (!selectedNamespace || !selectedSection) {
    if (sectionHandle === TAB_EMBED) {
      return <FormEmbed />;
    }

    if (sectionHandle === TAB_USAGE) {
      return <UsageSettings />;
    }

    return null;
  }

  const { properties } = selectedNamespace;

  return (
    <FormSettingsContainer>
      <Breadcrumb
        id="sub-settings"
        label={selectedSection.label}
        url={currentPath.pathname}
      />
      <SectionHeader>{translate(selectedSection?.label)}</SectionHeader>

      <SectionContainer>
        {properties
          .filter((property) => property.section === selectedSection?.handle)
          .filter((property) => property.handle !== "allowHtmlEmbeds")
          .filter((property) => property.visible)
          .map((property) => (
            <FieldComponent
              key={property.handle}
              definition={selectedNamespace}
              property={property}
            />
          ))}
      </SectionContainer>
    </FormSettingsContainer>
  );
};
