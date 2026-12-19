import { loadScriptOnce } from "./shared.js";

type CaptchaEuApi = {
  setup: (key: string) => void;
  getSolution: () => Promise<unknown>;
};

let loadedEndpoint: string | undefined;
let pending: Promise<unknown> = Promise.resolve();

export function solveCaptchaEu(
  key: string,
  endpoint = "https://www.captcha.eu",
): Promise<string> {
  const request = pending.then(async () => {
    if (!key) throw new Error("Captcha.eu public key is missing.");

    const browser = window as Window & { KROT?: CaptchaEuApi };
    const url = new URL(endpoint);
    if (url.protocol !== "https:") {
      throw new Error("Captcha.eu requires an HTTPS endpoint.");
    }
    if (loadedEndpoint && endpoint !== loadedEndpoint) {
      throw new Error(
        "Captcha.eu SDK is already loaded from another endpoint.",
      );
    }
    if (!browser.KROT) {
      await loadScriptOnce(`${endpoint}/sdk.js`, "freeform-captcha-eu-sdk");
    }
    loadedEndpoint = endpoint;
    const api = browser.KROT;
    if (!api) throw new Error("Captcha.eu SDK failed to load.");

    // The SDK uses a shared key. Keep setup and solving together across forms.
    api.setup(key);
    let timeout: ReturnType<typeof setTimeout> | undefined;
    try {
      const solution = await Promise.race([
        api.getSolution(),
        new Promise<never>((_, reject) => {
          timeout = setTimeout(
            () => reject(new Error("Captcha.eu timed out.")),
            10000,
          );
        }),
      ]);
      if (
        !solution ||
        typeof solution !== "object" ||
        Array.isArray(solution)
      ) {
        throw new Error("Captcha.eu returned an invalid solution.");
      }

      return JSON.stringify(solution);
    } finally {
      clearTimeout(timeout);
    }
  });

  pending = request.catch((): undefined => undefined);
  return request;
}
