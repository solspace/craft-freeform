import freeformConfig from "@config/freeform/freeform.config";
import {
  resolveNativeCpPath,
  resolveNativeUrl,
} from "@ff-client/utils/native-api";
import { baseUrl, generateUrl } from "@ff-client/utils/urls";

/**
 * Requests that do not go through axios (and its native interceptor): `EventSource` (import/export SSE streams),
 * iframes and popups. No-ops when native API is off (`FREEFORM_NATIVE_API=0`).
 */

/** `generateUrl("/api/export?server-token=x")` → native absolute URL when a native GET route exists. */
export const generateNativeUrl = (path: string, method = "get"): string => {
  const legacy = generateUrl(path);
  const native = resolveNativeUrl(freeformConfig.api, method, legacy, baseUrl);

  return native ? generateUrl(native) : legacy;
};

/** Native counterpart of `Craft.getCpUrl("freeform/api/...")`. */
export const getNativeCpUrl = (path: string, method = "get"): string =>
  Craft.getCpUrl(resolveNativeCpPath(freeformConfig.api, method, path));

/**
 * `EventSource` URL for an already generated legacy URL (`generateUrl("/api/export?server-token=…")`).
 * Rewritten to the native SSE stream (`api/native/export`) when the flag is on and the route exists.
 */
export const nativeEventSourceUrl = (url: string): string => {
  const native = resolveNativeUrl(freeformConfig.api, "get", url, baseUrl);

  return native ? generateUrl(native) : url;
};
