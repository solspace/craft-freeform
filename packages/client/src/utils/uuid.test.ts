import { afterEach, expect, it, vi } from "vitest";
import { generateUuid } from "./uuid";

afterEach(() => vi.unstubAllGlobals());

it("prefers the browser's native UUID generator", () => {
  const native = vi.fn(() => "00112233-4455-4677-8899-aabbccddeeff");
  const getRandomValues = vi.fn();
  vi.stubGlobal("crypto", { randomUUID: native, getRandomValues });

  expect(generateUuid()).toBe("00112233-4455-4677-8899-aabbccddeeff");
  expect(native).toHaveBeenCalledOnce();
  expect(getRandomValues).not.toHaveBeenCalled();
});

it("uses secure random bytes and sets the v4 version and variant over HTTP", () => {
  const getRandomValues = vi.fn((bytes: Uint8Array) => bytes.fill(0xff));
  vi.stubGlobal("crypto", { getRandomValues });

  expect(generateUuid()).toBe("ffffffff-ffff-4fff-bfff-ffffffffffff");
  expect(getRandomValues).toHaveBeenCalledOnce();
  expect(getRandomValues.mock.calls[0][0]).toHaveLength(16);
});
