import type Freeform from "@components/front-end/plugin/freeform";
import events from "@lib/plugin/constants/event-types";
import { createScript } from "@lib/plugin/helpers/html";
import type { FreeformHandler } from "types/form";

const maskScript =
  "https://cdnjs.cloudflare.com/ajax/libs/imask/6.0.7/imask.min.js";

declare const IMask: (
  input: HTMLInputElement,
  options: { mask: string },
) => unknown;

class InputMask implements FreeformHandler {
  private mounted = new WeakSet<HTMLInputElement>();

  constructor(private freeform: Freeform) {
    this.reload();
  }

  reload = () => {
    const inputs = this.freeform.form.querySelectorAll<HTMLInputElement>(
      "input[data-masked-input][data-pattern]",
    );
    if (!inputs.length) return;

    if (typeof IMask !== "function") {
      document.addEventListener(events.scripts.afterLoad, this.onScriptLoad);
      createScript(maskScript);
      return;
    }

    inputs.forEach((input) => {
      const mask = input.dataset.pattern;
      if (mask && !this.mounted.has(input)) {
        IMask(input, { mask });
        this.mounted.add(input);
      }
    });
  };

  private onScriptLoad = (event: Event) => {
    if (event instanceof CustomEvent && event.detail?.src === maskScript) {
      document.removeEventListener(events.scripts.afterLoad, this.onScriptLoad);
      this.reload();
    }
  };
}

export default InputMask;
