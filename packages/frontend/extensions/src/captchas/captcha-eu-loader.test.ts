import { afterEach, expect, it, vi } from "vitest";
import { solveCaptchaEu } from "./captcha-eu-loader.js";

afterEach(() => vi.unstubAllGlobals());

it("keeps the correct public key for overlapping challenges", async () => {
  let activeKey = "";
  let finishFirst: (value: { key: string }) => void = () => {};
  const firstResult = new Promise<{ key: string }>((resolve) => {
    finishFirst = resolve;
  });
  const setup = vi.fn((key: string) => {
    activeKey = key;
  });
  const getSolution = vi.fn(async () =>
    activeKey === "site-one" ? firstResult : { key: activeKey },
  );
  vi.stubGlobal("window", { KROT: { setup, getSolution } });

  const first = solveCaptchaEu("site-one");
  const second = solveCaptchaEu("site-two");
  await Promise.resolve();
  expect(setup.mock.calls).toEqual([["site-one"]]);

  finishFirst({ key: "site-one" });
  await expect(first).resolves.toBe('{"key":"site-one"}');
  await expect(second).resolves.toBe('{"key":"site-two"}');
});
