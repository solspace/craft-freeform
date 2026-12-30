import { Breadcrumb } from "@components/breadcrumbs/breadcrumbs";
import { Sidebar } from "@components/layout/sidebar/sidebar";
import { useAppDispatch, useAppSelector } from "@editor/store";
import { contextActions, FocusType } from "@editor/store/slices/context";
import translate from "@ff-client/utils/translations";
import type React from "react";
import { useEffect, useRef } from "react";
import { useResolvedPath, useSearchParams } from "react-router-dom";
import { SampleDataProvider } from "../../sample-data/sample-data.context";
import { DragContextProvider } from "./drag.context";
import { FieldLayout } from "./field-layout/field-layout";
import { FieldList } from "./field-list/field-list";
import { Grid } from "./layout.styles";
import { PropertyEditor } from "./property-editor/property-editor";

export const LayoutEditor: React.FC = () => {
  const currentPath = useResolvedPath("");
  const [params] = useSearchParams();
  const fieldUid = params.get("ffField");
  const pageUid = params.get("ffPage");
  const dispatch = useAppDispatch();
  const followed = useRef<string>(undefined);
  const targetPage = useAppSelector(({ layout }) => {
    if (pageUid) return layout.pages.find((page) => page.uid === pageUid)?.uid;
    if (!fieldUid) return;

    const field = layout.fields.find((item) => item.uid === fieldUid);
    const row = field && layout.rows.find((item) => item.uid === field.rowUid);
    let layoutUid = row?.layoutUid;
    const visited = new Set<string>();
    while (layoutUid && !visited.has(layoutUid)) {
      const page = layout.pages.find((item) => item.layoutUid === layoutUid);
      if (page) return page.uid;

      visited.add(layoutUid);
      const group = layout.fields.find(
        (item) => item.properties?.layout === layoutUid,
      );
      layoutUid = layout.rows.find(
        (item) => item.uid === group?.rowUid,
      )?.layoutUid;
    }
  });
  const target = fieldUid || pageUid;
  const type = fieldUid ? FocusType.Field : FocusType.Page;

  useEffect(() => {
    const key = `${currentPath.pathname}?${params}`;
    if (!targetPage || !target || followed.current === key) return;

    followed.current = key;
    dispatch(contextActions.setPage(targetPage));
    dispatch(contextActions.setFocusedItem({ type, uid: target }));
  }, [currentPath.pathname, dispatch, params, target, targetPage, type]);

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
