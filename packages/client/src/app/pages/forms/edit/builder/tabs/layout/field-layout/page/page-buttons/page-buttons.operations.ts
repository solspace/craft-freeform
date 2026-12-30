import { getPageButtonHandles } from "@components/form-controls/control-types/namespaced/page-buttons/button-layout/layout.operations";
import type { Page, PageButton } from "@editor/builder/types/layout";

type ButtonGroups = Array<Array<PageButton>>;

export const getButtonGroups = (page: Page, layout?: string): ButtonGroups => {
  const buttons = page.buttons;
  const settings: Record<string, PageButton> = {
    submit: {
      handle: "submit",
      label: buttons?.submitLabel || "Submit",
      enabled: true,
      assetId: buttons?.submitIcon?.[0] || undefined,
      iconPosition: buttons?.submitIconPosition || "left",
    },
    back: {
      handle: "back",
      label: buttons?.backLabel || "Back",
      enabled: true,
      assetId: buttons?.backIcon?.[0] || undefined,
      iconPosition: buttons?.backIconPosition || "left",
    },
    save: {
      handle: "save",
      label: buttons?.saveLabel || "Save",
      enabled: true,
      assetId: buttons?.saveIcon?.[0] || undefined,
      iconPosition: buttons?.saveIconPosition || "left",
    },
  };

  return getPageButtonHandles(page, layout).map((group) =>
    group.map((handle) => settings[handle]),
  );
};
