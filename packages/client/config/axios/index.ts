import { APIError } from "@ff-client/types/api";
import { resolveNativeUrl } from "@ff-client/utils/native-api";
import { generateUrl } from "@ff-client/utils/urls";
import axios from "axios";
import freeformConfig from "../freeform/freeform.config";

declare global {
  interface Window {
    Craft?: {
      csrfTokenName: string;
      csrfTokenValue: string;
    };
  }

  interface GlobalThis {
    Craft?: {
      csrfTokenName: string;
      csrfTokenValue: string;
    };
  }
}

const getCraftGlobal = (): GlobalThis["Craft"] => {
  if (typeof globalThis !== "undefined" && globalThis.Craft) {
    return globalThis.Craft;
  }

  if (typeof window !== "undefined" && window.Craft) {
    return window.Craft;
  }

  return undefined;
};

axios.defaults.baseURL = generateUrl("/");

if (axios.defaults.headers.get) {
  axios.defaults.headers.get.Accept = "application/json";
}

if (axios.defaults.headers.post) {
  axios.defaults.headers.post.Accept = "application/json";
}

// Native API (default on; `FREEFORM_NATIVE_API=0` to roll back): rewrite to native routes when listed.
axios.interceptors.request.use((config) => {
  const nativeUrl = resolveNativeUrl(
    freeformConfig.api,
    config.method,
    config.url,
    axios.defaults.baseURL ?? "",
  );

  if (nativeUrl) {
    config.url = nativeUrl;
  }

  return config;
});

// Inject the Craft CSRF token in all POST requests
axios.interceptors.request.use((config) => {
  const method = config.method?.toLowerCase();

  if (method && ["post", "put", "patch", "delete"].includes(method)) {
    if (config.data === undefined) {
      config.data = {};
    }

    const craft = getCraftGlobal();
    if (craft) {
      config.headers.set("X-CSRF-Token", craft.csrfTokenValue);
    }
  }

  return config;
});

axios.interceptors.response.use(null, (error) => {
  if (error.response?.data?.error) {
    error.message = error.response.data.error;
  }

  if (error.response?.data?.errors) {
    return Promise.reject(new APIError(error));
  }

  return Promise.reject(error);
});
