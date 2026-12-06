import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { HeaderContainer } from "@components/layout/blocks/header-container";
import { IntegrationsWrapper } from "@editor/builder/tabs/integrations/integrations.styles";
import { useSidebarSelect } from "@ff-client/hooks/use-sidebar-select";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { Outlet, useMatch } from "react-router-dom";
import { ProviderUpdatesDocsLink } from "./editor/editor.provider-updates";
import { IntegrationsEditorPanel } from "./index.styles";
import { useProviderUpdates } from "./provider-updates.queries";
import { Sidebar } from "./sidebar/sidebar";

const DisabledFeedDocsLink: React.FC = () => {
  const { data } = useProviderUpdates();
  return data?.enabled === false && data.archive ? (
    <ProviderUpdatesDocsLink archive={data.archive} />
  ) : null;
};

export const Integrations: React.FC = () => {
  const overview = useMatch("/integrations");
  useSidebarSelect("integrations");

  return (
    <div>
      <Breadcrumb id="integrations" label="Integrations" url="integrations" />
      <HeaderContainer extra={overview && <DisabledFeedDocsLink />}>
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
