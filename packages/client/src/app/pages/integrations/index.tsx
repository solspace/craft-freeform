import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { HeaderContainer } from "@components/layout/blocks/header-container";
import { IntegrationsWrapper } from "@editor/builder/tabs/integrations/integrations.styles";
import { useSidebarSelect } from "@ff-client/hooks/use-sidebar-select";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { Outlet, useMatch } from "react-router-dom";
import {
  IntegrationsEditorPanel,
  ProviderUpdatesArchiveLink,
} from "./index.styles";
import { useProviderUpdates } from "./provider-updates.queries";
import { Sidebar } from "./sidebar/sidebar";

const ProviderUpdatesDocsLink: React.FC = () => {
  const { data } = useProviderUpdates();
  if (!data?.archive) {
    return null;
  }

  return (
    <ProviderUpdatesArchiveLink
      className="btn"
      href={data.archive}
      target="_blank"
      rel="noreferrer"
    >
      <span>{translate("Provider Updates in Docs")}</span>
      <i className="fa-solid fa-up-right-from-square" aria-hidden="true" />
    </ProviderUpdatesArchiveLink>
  );
};

export const Integrations: React.FC = () => {
  const overview = useMatch("/integrations");
  useSidebarSelect("integrations");

  return (
    <div>
      <Breadcrumb id="integrations" label="Integrations" url="integrations" />
      <HeaderContainer extra={overview && <ProviderUpdatesDocsLink />}>
        {translate("Integrations")}
      </HeaderContainer>
      <IntegrationsWrapper>
        <Sidebar />
        <IntegrationsEditorPanel>
          <Outlet />
        </IntegrationsEditorPanel>
      </IntegrationsWrapper>
    </div>
  );
};
