import type { FreeformExtension } from "@solspace/freeform-core";
import { PACKAGE_VERSION } from "../version.js";
import { solveCaptchaEu } from "./captcha-eu-loader.js";

export const captchaEuExtension: FreeformExtension = {
  name: "captcha.captcha-eu",
  version: PACKAGE_VERSION,

  async buildPayload({ manifest, intent, setCaptchaToken }) {
    if (intent !== "submit" && intent !== "next") return;

    for (const captcha of manifest.security.captchas ?? []) {
      if (captcha.provider === "captcha-eu") {
        const solution = await solveCaptchaEu(
          captcha.siteKey ?? "",
          captcha.apiEndpoint,
        );
        setCaptchaToken(captcha.name, solution);
      }
    }
  },
};
