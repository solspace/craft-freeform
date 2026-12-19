import { Sidebar } from "@ff-client/app/components/layout/sidebar/sidebar";
import { useQueryFormIntegrations } from "@ff-client/queries/integrations";
import type { IntegrationCategory } from "@ff-client/types/integrations";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { useEffect } from "react";
import { useMatch, useNavigate, useParams } from "react-router-dom";

import { useLastTab } from "../../tabs.hooks";

import { Category } from "./category/category";
import { CategorySkeleton } from "./category/category.skeleton";
import { Wrapper } from "./list.styles";

export const List: React.FC = () => {
  const { formId } = useParams();
  const isIndex = !!useMatch("/forms/:formId/integrations");
  const navigate = useNavigate();

  const { data, isFetching } = useQueryFormIntegrations(
    formId && Number(formId),
  );

  const { lastTab } = useLastTab("integrations");

  useEffect(() => {
    if (!isIndex || !data) return;

    const remembered = data.find(
      ({ id, handle }) => `${id}/${handle}` === lastTab,
    );
    const selected = remembered ?? data.find(Boolean);
    if (selected) {
      navigate(`${selected.id}/${selected.handle}`, { replace: true });
    }
  }, [isIndex, data, lastTab, navigate]);

  if (!data && isFetching) {
    return (
      <Sidebar>
        <Wrapper>
          <CategorySkeleton />
        </Wrapper>
      </Sidebar>
    );
  }

  if (!data && !isFetching) {
    return (
      <Sidebar>
        <Wrapper />
      </Sidebar>
    );
  }

  const categories: Record<string, IntegrationCategory> = {};
  data.forEach((integration) => {
    const type = integration.navigationGroup ?? integration.type;
    if (!categories[type]) {
      categories[type] = {
        type,
        label: translate(
          type === "tracking-monitoring"
            ? "Tracking & Monitoring"
            : type.replace("-", " "),
        ),
        children: [],
      };
    }

    categories[type].children.push(integration);
  });

  return (
    <Sidebar $lean>
      <Wrapper>
        {Object.values(categories).map((category) => (
          <Category key={category.type} {...category} />
        ))}
      </Wrapper>
    </Sidebar>
  );
};
