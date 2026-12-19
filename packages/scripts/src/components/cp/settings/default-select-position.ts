const selector = "craft-select-rich.ff-defaults-select";
const observedPanes = new WeakSet<HTMLElement>();

export async function alignDefaultSelectMenus(): Promise<void> {
  if (!document.querySelector(selector)) return;
  await customElements.whenDefined("craft-select-rich");

  for (const select of document.querySelectorAll<
    HTMLElement & { updateComplete?: Promise<unknown> }
  >(selector)) {
    await select.updateComplete;
    const listbox =
      select.shadowRoot?.querySelector<HTMLElement>('[role="listbox"]');
    const pane = listbox?.parentElement;
    if (!pane || observedPanes.has(pane)) continue;
    observedPanes.add(pane);

    let offset = 0;
    const align = () => {
      let nextOffset = 0;
      // Craft's beta Popper correction skips top placements, where top is auto.
      // Keep its vertical placement and correct the horizontal edge only.
      if (pane.dataset.popperPlacement?.startsWith("top")) {
        const anchor = select.getBoundingClientRect();
        const menu = pane.getBoundingClientRect();
        const rtl = getComputedStyle(select).direction === "rtl";
        const left = rtl ? anchor.right - menu.width : anchor.left;
        const viewportWidth = document.documentElement.clientWidth;
        const aligned = Math.max(0, Math.min(left, viewportWidth - menu.width));
        nextOffset = Math.round(aligned - (menu.left - offset));
      }
      if (nextOffset === offset) return;
      offset = nextOffset;
      if (offset) pane.style.translate = `${offset}px`;
      else pane.style.removeProperty("translate");
    };

    new MutationObserver(align).observe(pane, {
      attributes: true,
      attributeFilter: ["style", "data-popper-placement"],
    });
    align();
  }
}
