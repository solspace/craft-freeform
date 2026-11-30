import events from "@lib/plugin/constants/event-types";
import type { FreeformResponseEvent } from "types/events";

type SnaptchaResponseEvent = FreeformResponseEvent & {
  response: { snaptchaTokens?: Record<string, string> };
};

document.addEventListener(
  events.form.ajaxAfterSubmit,
  (event: SnaptchaResponseEvent) => {
    const tokens = event.response.snaptchaTokens;
    if (!tokens) return;

    for (const input of event.form.querySelectorAll<HTMLInputElement>(
      "input[data-freeform-snaptcha]",
    )) {
      if (typeof tokens[input.name] === "string") {
        input.defaultValue = tokens[input.name];
        input.value = tokens[input.name];
      }
    }
  },
);
