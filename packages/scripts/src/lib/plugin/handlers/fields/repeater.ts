import type Freeform from "@components/front-end/plugin/freeform";
import events from "@lib/plugin/constants/event-types";
import type { FreeformHandler } from "types/form";

const selector = "[data-freeform-repeater]";
const placeholder = "__FF_REPEATER_ITEM__";

export default class RepeaterHandler implements FreeformHandler {
  constructor(private freeform: Freeform) {
    const { form } = freeform;
    form.addEventListener("click", this.click);
    form.addEventListener(events.form.reset, this.reset);
    this.reload();
  }

  reload(): void {
    this.freeform.form
      .querySelectorAll<HTMLElement>(selector)
      .forEach((root) => {
        this.update(root);
      });
  }

  private click = (event: Event): void => {
    if (!(event.target instanceof Element)) return;
    const button = event.target.closest<HTMLButtonElement>(
      "[data-repeater-add], [data-repeater-remove]",
    );
    const root = button?.closest<HTMLElement>(selector);
    if (!root) return;

    if (button.hasAttribute("data-repeater-add")) {
      if (button.getAttribute("aria-disabled") === "true") {
        this.announce(root, root.dataset.maximumMessage);
        return;
      }

      const item = this.append(root);
      this.update(root);
      if (!item) return;
      this.freeform._resetHandlers();
      this.notify(root, "added", this.label(item));
      const input = item.querySelector<HTMLElement>(
        'input:not([type="hidden"], [disabled]), select:not([disabled]), textarea:not([disabled])',
      );
      (input ?? item).focus();
      this.changed();
      return;
    }

    const item = button.closest<HTMLElement>("[data-repeater-item]");
    const items = this.items(root);
    if (!item || items.length <= Number(root.dataset.minimum)) return;

    const label = this.label(item);
    const position = items.indexOf(item);
    item.remove();
    this.update(root);
    this.notify(root, "removed", label);
    (
      items[position + 1] ??
      items[position - 1] ??
      root.querySelector<HTMLButtonElement>("[data-repeater-add]")
    )?.focus();
    this.freeform._resetHandlers();
    this.changed();
  };

  private changed(): void {
    this.freeform.form.dispatchEvent(
      new CustomEvent("freeform-repeater-changed", { bubbles: true }),
    );
  }

  private reset = (): void => {
    this.freeform.form
      .querySelectorAll<HTMLElement>(selector)
      .forEach((root) => {
        for (const item of this.items(root)) item.remove();

        for (let index = 0; index < Number(root.dataset.initial); index++) {
          this.append(root);
        }

        this.update(root);
        this.announce(root, "");
      });
    this.freeform._resetHandlers();
  };

  private append(root: HTMLElement): HTMLElement | null {
    const template = root.querySelector<HTMLTemplateElement>(
      "[data-repeater-template]",
    );
    const container = root.querySelector("[data-repeater-items]");
    const item = template?.content.firstElementChild?.cloneNode(true);
    if (!(item instanceof HTMLElement) || !container) return null;

    const index = Number(root.dataset.nextItem ?? "0");
    root.dataset.nextItem = String(index + 1);
    for (const element of [item, ...item.querySelectorAll("*")]) {
      for (const attribute of element.getAttributeNames()) {
        const value = element.getAttribute(attribute);
        if (value?.includes(placeholder)) {
          element.setAttribute(
            attribute,
            value.replaceAll(placeholder, String(index)),
          );
        }
      }
    }

    container.append(item);
    return item;
  }

  private items(root: HTMLElement): HTMLElement[] {
    return Array.from(
      root.querySelectorAll<HTMLElement>("[data-repeater-item]"),
    );
  }

  private update(root: HTMLElement): void {
    const items = this.items(root);
    let nextIndex = Number(root.dataset.nextItem ?? "0");

    for (const [position, item] of items.entries()) {
      const presence = item.querySelector<HTMLInputElement>(
        'input[name$="[_present]"]',
      );
      const key = presence?.name.match(/\[rows\]\[(\d+)\]/)?.[1];
      if (key) nextIndex = Math.max(nextIndex, Number(key) + 1);

      const label = item.querySelector("[data-repeater-label]");
      if (label)
        label.textContent = (root.dataset.itemLabel ?? "").replaceAll(
          "{n}",
          String(position + 1),
        );

      const remove = item.querySelector<HTMLButtonElement>(
        "[data-repeater-remove]",
      );
      if (remove) {
        remove.textContent = (root.dataset.removeLabel ?? "").replaceAll(
          "{n}",
          String(position + 1),
        );
        remove.hidden = items.length <= Number(root.dataset.minimum);
      }
    }

    root.dataset.nextItem = String(nextIndex);
    root
      .querySelector("[data-repeater-add]")
      ?.setAttribute(
        "aria-disabled",
        String(items.length >= Number(root.dataset.maximum)),
      );
  }

  private label(item: HTMLElement): string {
    return item.querySelector("[data-repeater-label]")?.textContent ?? "";
  }

  private notify(
    root: HTMLElement,
    action: "added" | "removed",
    label: string,
  ): void {
    this.announce(root, root.dataset[action]?.replaceAll("{item}", label));
  }

  private announce(root: HTMLElement, message = ""): void {
    const status = root.querySelector("[data-repeater-status]");
    if (status) status.textContent = message;
  }
}
