import { Sidebar } from "@components/layout/sidebar/sidebar";
import { pageSelecors } from "@editor/store/slices/layout/pages/pages.selectors";
import { useQueryFormRules } from "@ff-client/queries/rules";
import type React from "react";
import { useEffect } from "react";
import { useSelector } from "react-redux";
import { useMatch, useNavigate, useParams } from "react-router-dom";

import { useLastTab } from "../../tabs.hooks";
import { LoaderMiniMap } from "./mini-map.loader";
import { MiniMapWrapper } from "./mini-map.styles";
import { Page } from "./page/page";
import { SubmitForm } from "./submit/submit";

export const MiniMap: React.FC = () => {
  const { formId } = useParams();
  const isIndex = !!useMatch("/forms/:formId/rules");

  const { isFetching } = useQueryFormRules(Number(formId || 0));
  const pages = useSelector(pageSelecors.all);

  const { lastTab } = useLastTab("rules");
  const navigate = useNavigate();

  useEffect(() => {
    if (isIndex && lastTab) {
      navigate(lastTab, { replace: true });
    }
  }, [isIndex, lastTab, navigate]);

  return (
    <Sidebar>
      <MiniMapWrapper>
        {isFetching && <LoaderMiniMap />}
        {!isFetching &&
          pages.map((page) => <Page key={page.uid} page={page} />)}

        {pages.length > 1 && <SubmitForm />}
      </MiniMapWrapper>
    </Sidebar>
  );
};
