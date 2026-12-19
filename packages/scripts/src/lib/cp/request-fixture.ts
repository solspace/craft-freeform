import { expect, type MockInstance } from "vitest";

export const craftRequestFixture = {
  getCpUrl: (path: string) => `/admin/${path}`,
  csrfTokenName: "_token",
  csrfTokenValue: "csrf-test-token",
};

export function jsonResponse(payload: unknown, ok = true) {
  return { ok, json: async () => payload };
}

export function expectCpPost(
  request: MockInstance,
  call: number,
  route: string,
  fields: Record<string, string>,
) {
  expect(request).toHaveBeenNthCalledWith(
    call,
    `/admin/${route}`,
    expect.objectContaining({
      method: "POST",
      credentials: "same-origin",
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
      },
    }),
  );
  const body = request.mock.calls[call - 1][1].body as FormData;
  expect(Object.fromEntries(body.entries())).toEqual({
    ...fields,
    [craftRequestFixture.csrfTokenName]: craftRequestFixture.csrfTokenValue,
  });
}
