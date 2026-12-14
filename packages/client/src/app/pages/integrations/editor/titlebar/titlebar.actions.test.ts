import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { connectionActions, showAuthWindow } from "./titlebar.actions";

beforeEach(() => {
  vi.useFakeTimers();
  vi.stubGlobal("Craft", { getCpUrl: (path: string) => `/${path}` });
});
afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

function setup() {
  const popup = { close: vi.fn(), closed: false } as unknown as Window;
  vi.spyOn(window, "open").mockReturnValue(popup);
  const success = vi.fn();
  const failure = vi.fn();
  const cleanup = showAuthWindow(2, success, failure);
  const message = (
    data: unknown,
    origin = location.origin,
    source: Window = popup,
  ) => {
    window.dispatchEvent(new MessageEvent("message", { data, origin, source }));
  };
  return { popup, success, failure, cleanup, message };
}

describe("integration authorization popup", () => {
  it("accepts success only from the authorization popup and cleans up", () => {
    const { popup, success, failure, message } = setup();
    const outcome = { type: "oauth2", status: "success" };
    message(outcome, "https://other.test");
    message(outcome, location.origin, window);
    message({ type: "oauth2" });
    message({ type: "oauth2", status: "pending" });
    message(null);
    expect(success).not.toHaveBeenCalled();
    expect(popup.close).not.toHaveBeenCalled();
    message(outcome);
    expect(popup.close).toHaveBeenCalledOnce();
    expect(success).toHaveBeenCalledOnce();
    expect(failure).not.toHaveBeenCalled();
    expect(vi.getTimerCount()).toBe(0);
    message(outcome);
    expect(success).toHaveBeenCalledOnce();
  });
  it("reports the callback error in settings and closes the window", () => {
    const { popup, success, failure, message } = setup();
    const error = "Mailchimp rejected the Client ID or Client Secret.";
    const outcome = { type: "oauth2", status: "error", message: error };
    message(outcome, "https://other.test");
    message(outcome, location.origin, window);
    expect(failure).not.toHaveBeenCalled();
    expect(popup.close).not.toHaveBeenCalled();
    message(outcome);
    expect(failure).toHaveBeenCalledExactlyOnceWith({
      status: "error",
      message: error,
    });
    expect(success).not.toHaveBeenCalled();
    expect(popup.close).toHaveBeenCalledOnce();
    expect(vi.getTimerCount()).toBe(0);
  });
  it("ignores malformed error details", () => {
    const { failure, message } = setup();
    message({ type: "oauth2", status: "error", message: { error: "test" } });
    expect(failure).toHaveBeenCalledExactlyOnceWith({ status: "error" });
    expect(vi.getTimerCount()).toBe(0);
  });
  it("handles blocked popups", () => {
    vi.spyOn(window, "open").mockReturnValue(null);
    const failure = vi.fn();
    showAuthWindow(2, vi.fn(), failure)();
    expect(failure).toHaveBeenCalledExactlyOnceWith({ status: "blocked" });
    expect(vi.getTimerCount()).toBe(0);
  });
  it("reports a closed popup", () => {
    const { popup, failure } = setup();
    Object.defineProperty(popup, "closed", { value: true });
    vi.advanceTimersByTime(500);
    expect(failure).toHaveBeenCalledExactlyOnceWith({ status: "closed" });
    expect(vi.getTimerCount()).toBe(0);
  });
  it("closes the old popup and stops listening on navigation", () => {
    const { popup, cleanup, message, success, failure } = setup();
    cleanup();
    message({ type: "oauth2", status: "success" });
    expect(popup.close).toHaveBeenCalledOnce();
    expect(success).not.toHaveBeenCalled();
    expect(failure).not.toHaveBeenCalled();
    expect(vi.getTimerCount()).toBe(0);
  });
});

describe("connection actions", () => {
  it("distinguishes OAuth setup and recovery from a retryable connection check", () => {
    expect(connectionActions("unauthorized", "oauth")).toEqual([
      { type: "authorize", label: "Authorize" },
    ]);
    expect(connectionActions("unauthorized", "oauth", true)).toEqual([
      { type: "authorize", label: "Reconnect" },
    ]);
    expect(connectionActions("error", "oauth", true)).toEqual([
      { type: "authorize", label: "Reconnect" },
    ]);
    expect(connectionActions("error", "oauth")).toEqual([
      { type: "check", label: "Retry check" },
      { type: "authorize", label: "Reconnect" },
    ]);
    expect(connectionActions("authorized", "oauth")).toEqual([
      { type: "check", label: "Check connection" },
      { type: "authorize", label: "Reconnect" },
    ]);
  });

  it("uses verification for stored credentials and preserves provider setup", () => {
    expect(connectionActions("unauthorized", "credentials")).toEqual([
      { type: "authorize", label: "Verify credentials" },
    ]);
    expect(connectionActions("error", "credentials", true)).toEqual([
      { type: "authorize", label: "Verify credentials" },
    ]);
    expect(connectionActions("authorized", "credentials")).toEqual([
      { type: "check", label: "Check connection" },
    ]);
    expect(connectionActions("unauthorized", "provider")).toEqual([
      { type: "authorize", label: "Authorize" },
    ]);
    expect(connectionActions("pending", "oauth")).toEqual([]);
  });
});
