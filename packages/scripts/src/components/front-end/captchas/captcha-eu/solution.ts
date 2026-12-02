import events from "@lib/plugin/constants/event-types";
import type { FreeformEvent } from "types/events";
import { solveCaptchaEu } from "../../../../../../frontend/extensions/src/captchas/captcha-eu-loader";

document.addEventListener(events.form.submit, (event: FreeformEvent) => {
  if (event.isBackButtonPressed) return;

  const containers = event.form.querySelectorAll<HTMLElement>(
    '[data-captcha="captcha-eu"]',
  );
  if (!containers.length) return;

  event.addCallback(async () => {
    for (const container of containers) {
      const input = container.querySelector<HTMLInputElement>(
        'input[type="hidden"]',
      );
      if (!input) continue;

      input.value = "";
      try {
        input.value = await solveCaptchaEu(
          container.dataset.sitekey ?? "",
          container.dataset.endpoint,
        );
      } catch {
        // The server reports missing solutions using the integration's error message.
      }
    }
  });
});
