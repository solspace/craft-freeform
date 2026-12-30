import { act } from "react";
import { createRoot } from "react-dom/client";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { SecurityCheckupTip } from "./security-checkup-tip";

const { post, freeform, tip } = vi.hoisted(() => {
  const tip = {
    userKey: "security-checkup-admin",
    dismissUrl: "/admin/actions/freeform/settings/dismiss-security-checkup-tip",
    checkupUrl: "/admin/freeform/settings/security-checkup",
    scanUrl: "/admin/freeform/settings/security-checkup?tab=twig-scan",
  };

  return {
    post: vi.fn(),
    tip,
    freeform: { securityCheckupTip: tip as typeof tip | null },
  };
});

vi.mock("@config/freeform/freeform.config", () => ({
  default: { metadata: { freeform } },
}));
vi.mock("axios", () => ({ default: { post } }));

let container: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

beforeEach(() => {
  (
    globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }
  ).IS_REACT_ACT_ENVIRONMENT = true;
  freeform.securityCheckupTip = tip;
  post.mockReset();
  container = document.createElement("div");
  document.body.append(container);
  root = createRoot(container);
});

afterEach(() => {
  act(() => root.unmount());
  container.remove();
  localStorage.clear();
});

it("shows no banner when the account has no tip to display", () => {
  freeform.securityCheckupTip = null;
  act(() => root.render(<SecurityCheckupTip />));
  expect(container.querySelector("aside")).toBeNull();
});

it("links to both views and stays dismissed after revisiting Forms once the account preference saves", async () => {
  post.mockRejectedValueOnce(new Error("Offline")).mockResolvedValueOnce({});
  act(() => root.render(<SecurityCheckupTip />));

  expect(
    Array.from(container.querySelectorAll("a"), (link) =>
      link.getAttribute("href"),
    ),
  ).toEqual([tip.checkupUrl, tip.scanUrl]);

  const dismiss = container.querySelector("button")!;
  await act(async () => dismiss.click());
  expect(container.querySelector('[role="alert"]')).not.toBeNull();
  expect(dismiss.disabled).toBe(false);

  await act(async () => dismiss.click());
  expect(post).toHaveBeenCalledWith(tip.dismissUrl);
  expect(container.querySelector("aside")).toBeNull();

  act(() => root.render(<SecurityCheckupTip key="revisited" />));
  expect(container.querySelector("aside")).toBeNull();
});
