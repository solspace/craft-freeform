import type { Page } from "@editor/builder/types/layout";
import type { LayoutElement } from "./layout.types";

export const extractElements = (layout: string): LayoutElement[] => {
  const groups = layout.split(" ");
  const layoutElements: LayoutElement[] = [];
  groups.forEach((group, idx) => {
    if (idx > 0) {
      layoutElements.push({ type: "space" });
    }
    group.split("|").forEach((element) => {
      const layoutElement: LayoutElement = {
        type: element,
      };
      layoutElements.push(layoutElement);
    });
  });

  return layoutElements;
};

export const layoutAlignment = (groups: string[][]) =>
  groups.length === 1
    ? "left"
    : groups.length === 3
      ? "center"
      : !groups[0].length
        ? "right"
        : !groups[1].length
          ? "left"
          : "split";

export const defaultPageButtonLayout = "save back|submit";

export function getPageButtonHandles(
  page: Pick<Page, "order" | "buttons">,
  layout = page.buttons?.layout,
): string[][] {
  const groups = (layout || defaultPageButtonLayout)
    .replace(/\s+/g, " ")
    .split(" ")
    .map((group) => group.split("|"));
  const enabled: string[] = [
    page.buttons?.save && "save",
    page.order !== 0 && page.buttons?.back && "back",
    "submit",
  ].filter((button) => typeof button === "string");
  const submitGroup = groups.find((group) => group.includes("submit"));
  if (submitGroup) {
    // Submit-only presets and imported layouts can omit optional buttons.
    const missing = enabled.filter(
      (button) => !groups.some((group) => group.includes(button)),
    );
    submitGroup.splice(submitGroup.indexOf("submit"), 0, ...missing);
  }

  return groups.map((group) =>
    group.filter((button) => enabled.includes(button)),
  );
}

/** Resolve the stored layout before collapsing visually equivalent choices. */
export function pageButtonLayoutChoices(
  layouts: string[],
  value: string | undefined,
  page: Pick<Page, "order" | "buttons">,
) {
  const currentLayout = value || defaultPageButtonLayout;
  const key = (groups: string[][]) =>
    JSON.stringify([
      layoutAlignment(groups),
      groups.filter((group) => group.length),
    ]);
  const candidates = [...layouts];
  // Wizard and imported forms can use shorthand such as `submit`.
  if (!candidates.includes(currentLayout)) candidates.push(currentLayout);
  const items: { layout: string; groups: string[][] }[] = [];
  for (const layout of candidates) {
    const groups = getPageButtonHandles(page, layout);
    const existing = items.findIndex(
      (item) => key(item.groups) === key(groups),
    );
    if (existing === -1) items.push({ layout, groups });
    else if (layout === currentLayout) items[existing] = { layout, groups };
  }
  const selected = items.find((item) => item.layout === currentLayout);
  return { items, selected, alignment: layoutAlignment(selected.groups) };
}
