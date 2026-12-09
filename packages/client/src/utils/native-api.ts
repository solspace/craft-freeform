/**
 * Routes builder requests to native Craft 6 Laravel API endpoints (`freeform/api/native/...`).
 *
 * Client callers continue requesting canonical URLs (`/api/forms/1`, `/export/forms/init`, ...).
 * When native routing is enabled (default; set `FREEFORM_NATIVE_API=0` to disable), the server provides
 * the registered route manifest (`config.api.nativeRoutes`), and requests matching an HTTP method and path
 * are transparently rewritten to the native route.
 */

export type NativeRoute = {
  /** Upper-case HTTP verbs, without HEAD/OPTIONS. */
  methods: string[];
  /** Anchored regex source, relative to `freeform/api/native/`. */
  pattern: string;
};

export type NativeApiConfig = {
  native: boolean;
  nativeRoutes: NativeRoute[];
};

export const NATIVE_SEGMENT = "api/native";

/** Legacy paths that live outside `api/` but are still API calls (import/export data utility). */
const LEGACY_NON_API_PREFIXES = ["export/", "import/"];

type CompiledRoute = { methods: string[]; regex: RegExp };

const compileCache = new WeakMap<NativeRoute[], CompiledRoute[]>();

const compile = (routes: NativeRoute[]): CompiledRoute[] => {
  let compiled = compileCache.get(routes);
  if (!compiled) {
    compiled = routes.map((route) => ({
      methods: route.methods,
      regex: new RegExp(route.pattern),
    }));
    compileCache.set(routes, compiled);
  }

  return compiled;
};

/**
 * Splits a request URL into the part relative to the Freeform base URL and its query string.
 * Returns `null` for URLs that are not under the base URL (external requests).
 */
const splitUrl = (
  url: string,
  baseUrl: string,
): { path: string; query: string } | null => {
  let relative = url;

  if (/^https?:\/\//i.test(url)) {
    const base = baseUrl.replace(/\/+$/, "");
    if (!url.startsWith(`${base}/`) && url !== base) {
      return null;
    }

    relative = url.slice(base.length);
  }

  const [path, ...rest] = relative.split("?");

  return {
    path: path.replace(/^\/+/, "").replace(/\/+$/, ""),
    query: rest.length ? `?${rest.join("?")}` : "",
  };
};

/**
 * Returns the native replacement for a request URL, or `null` when the request must stay as is.
 */
export const resolveNativeUrl = (
  api: NativeApiConfig | undefined,
  method: string | undefined,
  url: string | undefined,
  baseUrl: string,
): string | null => {
  if (!api?.native || !url) {
    return null;
  }

  const split = splitUrl(url, baseUrl);
  if (!split) {
    return null;
  }

  const verb = (method ?? "get").toUpperCase();
  const { path, query } = split;

  let rest: string | null = null;
  if (path.startsWith("api/")) {
    rest = path.slice("api/".length);
  } else if (
    LEGACY_NON_API_PREFIXES.some((prefix) => path.startsWith(prefix))
  ) {
    rest = path;
  }

  // Already native, or not an API call.
  if (rest === null || rest.startsWith("native/")) {
    return null;
  }

  const hasNativeRoute = compile(api.nativeRoutes ?? []).some(
    (route) => route.methods.includes(verb) && route.regex.test(rest),
  );

  return hasNativeRoute ? `${NATIVE_SEGMENT}/${rest}${query}` : null;
};

/**
 * Same as {@link resolveNativeUrl}, for control-panel style paths that are not requested through axios
 * (iframes, `window.open`, links): `freeform/api/forms/widgets/editor?x=1` → `freeform/api/native/forms/widgets/editor?x=1`.
 * Paths that are not `freeform/...` API calls, or have no native route, are returned unchanged.
 */
export const resolveNativeCpPath = (
  api: NativeApiConfig | undefined,
  method: string,
  path: string,
): string => {
  const prefix = "freeform/";
  const trimmed = path.replace(/^\/+/, "");
  if (!trimmed.startsWith(prefix)) {
    return path;
  }

  const native = resolveNativeUrl(
    api,
    method,
    trimmed.slice(prefix.length),
    prefix,
  );

  return native ? `${prefix}${native}` : path;
};
