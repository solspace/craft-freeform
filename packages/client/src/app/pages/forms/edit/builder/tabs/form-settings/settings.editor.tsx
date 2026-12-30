import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { useQueryFormSettings } from "@ff-client/queries/forms";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { lazy, Suspense } from "react";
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
      return (
        <Suspense
          fallback={<p role="status">{translate("Loading statistics…")}</p>}
        >
          <FormUsage />
        </Suspense>
      );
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
            .filter((property) => property.section === selectedSection.handle)
            .filter((property) => property.handle !== "allowHtmlEmbeds")
            .filter((property) => property.visible)
            .map((property) => (
              <FieldComponent
                key={`${namespace.handle}.${property.handle}`}
                namespace={namespace.handle}
                property={property}
              />
            )),
        )}
      </SectionContainer>
    </FormSettingsContainer>
  );
};
