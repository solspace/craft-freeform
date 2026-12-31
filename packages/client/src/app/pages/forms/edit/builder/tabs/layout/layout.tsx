import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { Sidebar } from "@components/layout/sidebar/sidebar";
import { useAppDispatch, useAppSelector } from "@editor/store";
import { contextActions, FocusType } from "@editor/store/slices/context";
import { layoutSelectors } from "@editor/store/slices/layout/layouts/layouts.selectors";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { useEffect } from "react";
import { useLocation, useResolvedPath } from "react-router-dom";
import { SampleDataProvider } from "../../sample-data/sample-data.context";
import { DragContextProvider } from "./drag.context";
import { FieldLayout } from "./field-layout/field-layout";
import { FieldList } from "./field-list/field-list";
import { Grid } from "./layout.styles";
import { PropertyEditor } from "./property-editor/property-editor";

export const LayoutEditor: React.FC = () => {
  const dispatch = useAppDispatch();
  const currentPath = useResolvedPath("");
  const { search } = useLocation();
  const params = new URLSearchParams(search);
  const fieldUid = params.get("ffField");
  const pageUid = params.get("ffPage");
  const hasField = useAppSelector((state) =>
    Boolean(
      fieldUid && state.layout.fields.some((field) => field.uid === fieldUid),
    ),
  );
  const page = useAppSelector((state) => {
    if (fieldUid) {
      return layoutSelectors.cartographed
        .pageFieldList(state)
        .find(({ fields }) => fields.some((field) => field.uid === fieldUid))
        ?.page;
    }
    return pageUid
      ? state.layout.pages.find((page) => page.uid === pageUid)?.uid
      : undefined;
  });

  useEffect(() => {
    if (page) dispatch(contextActions.setPage(page));
    if (fieldUid && hasField) {
      dispatch(
        contextActions.setFocusedItem({ uid: fieldUid, type: FocusType.Field }),
      );
    } else if (page && pageUid) {
      dispatch(
        contextActions.setFocusedItem({ uid: page, type: FocusType.Page }),
      );
    }
  }, [dispatch, fieldUid, hasField, page, pageUid]);

  return (
    <DragContextProvider>
      <SampleDataProvider>
        <Breadcrumb
          id="layout"
          label={translate("Layout")}
          url={currentPath.pathname}
        />
        <Grid>
          <Sidebar $noPadding>
            <PropertyEditor />
            <FieldList />
          </Sidebar>
          <FieldLayout />
        </Grid>
      </SampleDataProvider>
    </DragContextProvider>
  );
};
