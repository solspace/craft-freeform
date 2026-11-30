import type {
  FreeformExtension,
  ManifestCaptchaSecurity,
} from "@solspace/freeform-core";
import { PACKAGE_VERSION } from "../version.js";

export function createQuestionExtension(): FreeformExtension {
  const answers = new WeakMap<ManifestCaptchaSecurity, HTMLInputElement>();

  return {
    name: "captcha.question",
    version: PACKAGE_VERSION,

    mountCaptcha({ captcha, element }) {
      if (captcha.provider !== "question") return;

      const label = document.createElement("label");
      label.append(document.createTextNode(captcha.question ?? ""));
      const input = document.createElement("input");
      input.type = "text";
      input.autocomplete = "off";
      input.setAttribute("aria-required", "true");
      label.append(" ", input);
      element.replaceChildren(label);
      answers.set(captcha, input);

      return () => {
        answers.delete(captcha);
        label.remove();
      };
    },

    buildPayload({ manifest, intent, setCaptchaToken }) {
      if (intent !== "submit" && intent !== "next") return;

      for (const captcha of manifest.security.captchas ?? []) {
        const answer = answers.get(captcha)?.value;
        if (answer && captcha.challenge) {
          setCaptchaToken(
            captcha.name,
            JSON.stringify({ answer, challenge: captcha.challenge }),
          );
        }
      }
    },
  };
}

export const questionExtension = createQuestionExtension();
