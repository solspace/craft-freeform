import { Sidebar } from "@components/layout/sidebar/sidebar";
import config from "@config/freeform/freeform.config";
import { SettingsOwnership } from "@editor/builder/tabs/form-settings/settings.ownership";
import { formSelectors } from "@editor/store/slices/form/form.selectors";
import { Icon } from "@ff-client/assets/icons/icon";
import { useQueryFormSettings } from "@ff-client/queries/forms";
import { PropertyType } from "@ff-client/types/properties";
import classes from "@ff-client/utils/classes";
import { hasErrors } from "@ff-client/utils/errors";
import translate from "@ff-client/utils/translations";
import DOMPurify from "dompurify";
import type React from "react";
import { useMemo } from "react";
import { useSelector } from "react-redux";
import { useNavigate, useParams } from "react-router-dom";

import { useLastTab } from "../tabs.hooks";

import NewsIcon from "./news.icon";
import { TAB_ADVANCED_TWIG, TAB_EMBED, TAB_USAGE } from "./settings";
import {
  SectionIcon,
  SectionLink,
  SectionWrapper,
} from "./settings.sidebar.styles";

export const SettingsSidebar: React.FC = () => {
  const limitations = config.limitations;
  const navigate = useNavigate();
  const { setLastTab } = useLastTab("settings");
  const { sectionHandle } = useParams();

  const formErrors = useSelector(formSelectors.errors);
  const settings = useSelector(formSelectors.settings.all());

  const { data } = useQueryFormSettings();
  const sections = useMemo(
    () =>
      data?.flatMap((namespace) =>
        namespace.sections.map((section) => ({
          ...section,
          iconMarkup: { __html: DOMPurify.sanitize(section.icon) },
        })),
      ),
    [data],
  );
  if (!sections) {
    return null;
  }

  const sectionsWithErrors: string[] = [];
  const advancedTwigEnabled = data.some((namespace) =>
    namespace.properties.some(
      (property) =>
        property.section === TAB_ADVANCED_TWIG &&
        property.type === PropertyType.Boolean &&
        property.visible &&
        (property.handle !== "allowAdvancedSaveRedirectTwig" ||
          config.metadata.freeform.advancedSaveRedirectTwigEnabled) &&
        settings[namespace.handle]?.[property.handle] === true,
    ),
  );

  data.forEach((namespace) => {
    namespace.properties.forEach((prop) => {
      if (hasErrors(formErrors?.[namespace.handle]?.[prop.handle])) {
        if (!sectionsWithErrors.includes(prop.section)) {
          sectionsWithErrors.push(prop.section);
        }
      }
    });
  });

  return (
    <Sidebar $lean data-wizard-tour="settings">
      <SectionWrapper>
        {sections
          .filter((section) =>
            limitations.can(`settings.tab.${section.handle}`),
          )
          .map((section) => (
            <SectionLink
              key={section.handle}
              onClick={() => {
                setLastTab(section.handle);
                navigate(`${section.handle}`);
              }}
              className={classes(
                sectionHandle === section.handle && "active",
                sectionsWithErrors.includes(section.handle) && "errors",
                section.handle === TAB_ADVANCED_TWIG &&
                  advancedTwigEnabled &&
                  "twig-enabled",
              )}
            >
              <SectionIcon dangerouslySetInnerHTML={section.iconMarkup} />
              {translate(section.label)}
            </SectionLink>
          ))}

        <SectionLink
          onClick={() => {
            setLastTab(TAB_EMBED);
            navigate(TAB_EMBED);
          }}
          className={classes(sectionHandle === TAB_EMBED && "active")}
        >
          <SectionIcon>
            <Icon name="code" aria-hidden="true" />
          </SectionIcon>
          {translate("Embed Form")}
        </SectionLink>

        <SectionLink
          onClick={() => {
            setLastTab(TAB_USAGE);
            navigate(TAB_USAGE);
          }}
          className={classes(sectionHandle === TAB_USAGE && "active")}
        >
          <SectionIcon>
            <NewsIcon />
          </SectionIcon>
          {translate("Usage & Stats")}
        </SectionLink>
      </SectionWrapper>
      <SettingsOwnership />
    </Sidebar>
  );
};
