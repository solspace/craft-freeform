import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { HeaderContainer } from "@components/layout/blocks/header-container";
import translate from "@ff-client/utils/translations";
import type { FC } from "react";
import { Outlet, useMatch } from "react-router-dom";
import { ProviderUpdatesDocsLink } from "./editor/editor.provider-updates";
import {
  IntegrationsEditorPanel,
  IntegrationsLayout,
  IntegrationsWrapper,
} from "./index.styles";
import { useProviderUpdates } from "./provider-updates.queries";
import { Sidebar } from "./sidebar/sidebar";

const DisabledFeedDocsLink: FC = () => {
  const { data } = useProviderUpdates();
  return data?.enabled === false && data.archive ? (
    <ProviderUpdatesDocsLink archive={data.archive} />
  ) : null;
};

export const Integrations: FC = () => {
  const overview = useMatch("/integrations");
  return (
    <IntegrationsLayout className="freeform-integration-layout">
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
    </IntegrationsLayout>
  );
};
