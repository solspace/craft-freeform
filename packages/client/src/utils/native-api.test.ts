import { describe, expect, it } from "vitest";
import {
  type NativeApiConfig,
  resolveNativeCpPath,
  resolveNativeUrl,
} from "./native-api";

const BASE = "https://example.test/admin/freeform";

const api: NativeApiConfig = {
  native: true,
  nativeRoutes: [
    { methods: ["GET"], pattern: "^forms$" },
    { methods: ["POST"], pattern: "^forms$" },
    { methods: ["GET"], pattern: "^forms\\/(?:[0-9]+)$" },
    { methods: ["GET"], pattern: "^forms\\/settings$" },
    { methods: ["POST"], pattern: "^export\\/forms\\/init$" },
    { methods: ["GET"], pattern: "^import\\/formie\\/v3\\/data$" },
    { methods: ["POST"], pattern: "^import\\/prepare$" },
  ],
};

describe("resolveNativeUrl", () => {
  it("never rewrites while the flag is off", () => {
    expect(
      resolveNativeUrl({ ...api, native: false }, "get", "/api/forms", BASE),
    ).toBeNull();
    expect(resolveNativeUrl(undefined, "get", "/api/forms", BASE)).toBeNull();
  });

  it("rewrites legacy api paths that have a native route", () => {
    expect(resolveNativeUrl(api, "get", "/api/forms", BASE)).toBe(
      "api/native/forms",
    );
    expect(resolveNativeUrl(api, "get", "api/forms/12", BASE)).toBe(
      "api/native/forms/12",
    );
    expect(resolveNativeUrl(api, "get", "/api/forms/settings", BASE)).toBe(
      "api/native/forms/settings",
    );
  });

  it("matches on the HTTP method", () => {
    expect(resolveNativeUrl(api, "post", "/api/forms", BASE)).toBe(
      "api/native/forms",
    );
    expect(resolveNativeUrl(api, "delete", "/api/forms", BASE)).toBeNull();
    expect(resolveNativeUrl(api, "post", "/api/forms/12", BASE)).toBeNull();
  });

  it("keeps endpoints without a native route on the legacy API", () => {
    expect(resolveNativeUrl(api, "get", "/api/forms/abc", BASE)).toBeNull();
    expect(
      resolveNativeUrl(api, "get", "/api/ab-tests/dashboard", BASE),
    ).toBeNull();
    expect(
      resolveNativeUrl(api, "get", "/api/export?server-token=x", BASE),
    ).toBeNull();
  });

  it("preserves the query string", () => {
    expect(
      resolveNativeUrl(api, "get", "/api/forms?site=default&page=2", BASE),
    ).toBe("api/native/forms?site=default&page=2");
  });

  it("handles absolute URLs under the base URL only", () => {
    expect(resolveNativeUrl(api, "get", `${BASE}/api/forms`, BASE)).toBe(
      "api/native/forms",
    );
    expect(
      resolveNativeUrl(api, "get", "https://other.test/api/forms", BASE),
    ).toBeNull();
  });

  it("covers the legacy import/export paths that sit outside api/", () => {
    expect(resolveNativeUrl(api, "post", "/export/forms/init", BASE)).toBe(
      "api/native/export/forms/init",
    );
    expect(resolveNativeUrl(api, "get", "/import/formie/v3/data", BASE)).toBe(
      "api/native/import/formie/v3/data",
    );
    expect(resolveNativeUrl(api, "post", "/api/import/prepare", BASE)).toBe(
      "api/native/import/prepare",
    );
  });

  it("does not double-prefix native URLs or touch page routes", () => {
    expect(resolveNativeUrl(api, "get", "/api/native/forms", BASE)).toBeNull();
    expect(resolveNativeUrl(api, "get", "/forms", BASE)).toBeNull();
  });
});

describe("resolveNativeCpPath", () => {
  const withRoutes: NativeApiConfig = {
    native: true,
    nativeRoutes: [
      { methods: ["GET", "POST"], pattern: "^forms\\/widgets\\/editor$" },
      {
        methods: ["GET"],
        pattern: "^forms\\/widgets\\/(?:[a-z0-9-]+)\\/body$",
      },
    ],
  };

  it("rewrites control-panel API paths that have a native route", () => {
    expect(
      resolveNativeCpPath(
        withRoutes,
        "get",
        "freeform/api/forms/widgets/editor?x=1",
      ),
    ).toBe("freeform/api/native/forms/widgets/editor?x=1");
    expect(
      resolveNativeCpPath(
        withRoutes,
        "get",
        "freeform/api/forms/widgets/ab-1/body?siteId=1",
      ),
    ).toBe("freeform/api/native/forms/widgets/ab-1/body?siteId=1");
  });

  it("leaves other paths and the flag-off state alone", () => {
    expect(
      resolveNativeCpPath(
        withRoutes,
        "get",
        "freeform/integrations/1/authorize",
      ),
    ).toBe("freeform/integrations/1/authorize");
    expect(
      resolveNativeCpPath(withRoutes, "get", "plugin-store/freeform"),
    ).toBe("plugin-store/freeform");
    expect(
      resolveNativeCpPath(
        { ...withRoutes, native: false },
        "get",
        "freeform/api/forms/widgets/editor",
      ),
    ).toBe("freeform/api/forms/widgets/editor");
  });
});
