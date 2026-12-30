// @vitest-environment jsdom
import type {
  ExtensionSubmitContext,
  FieldMountContext,
} from "@solspace/freeform-core";
import { afterEach, expect, it, vi } from "vitest";

const sdk = vi.hoisted(() => ({
  elements: vi.fn(),
  destroy: vi.fn(),
  confirm: vi.fn(),
}));

vi.mock("@stripe/stripe-js", () => ({
  loadStripe: async () => ({
    elements: sdk.elements,
    confirmPayment: sdk.confirm,
  }),
}));

import { createStripePaymentExtension } from "./index.js";

afterEach(() => {
  vi.unstubAllGlobals();
  vi.resetAllMocks();
});

async function fixture(fetch: ReturnType<typeof vi.fn>) {
  vi.stubGlobal("fetch", fetch);
  sdk.elements.mockReturnValue({
    create: () => ({ mount: vi.fn(), destroy: sdk.destroy }),
    fetchUpdates: vi.fn().mockResolvedValue({}),
  });

  const extension = createStripePaymentExtension();
  const values = { name: "Example Buyer", amount: "", payment: "" };
  const field = {
    type: "stripe",
    handle: "payment",
    required: true,
    frontend: {
      config: {
        publishableKey: "test",
        integration: "checkout",
        site: "default",
        intentUrl: "/stripe/intents",
        amountUrlTemplate: "/stripe/intents/{paymentIntentId}/amount",
        checkpointUrl: "/stripe/checkpoint",
        amountFields: ["amount"],
      },
    },
  };
  const manifest = { security: {}, endpoints: {}, fields: { payment: field } };
  const cleanup = await extension.mount?.({
    element: document.createElement("div"),
    getValues: () => values,
    setValue: (id: string) => {
      values.payment = id;
    },
    baseUrl: "https://example.test",
    field,
    manifest,
  } as unknown as FieldMountContext);
  const submit = { intent: "submit", manifest, values };
  return {
    submit: () =>
      extension.beforeSubmit?.(submit as unknown as ExtensionSubmitContext),
    cleanup,
    values,
  };
}

it("refreshes an expired checkout and keeps the latest form values", async () => {
  const fetch = vi
    .fn()
    .mockResolvedValueOnce(Response.json({ id: "pi_old", secret: "old" }))
    .mockResolvedValueOnce(Response.json({ restart: true }, { status: 409 }))
    .mockResolvedValueOnce(Response.json({ id: "pi_new", secret: "new" }));
  const { submit, cleanup, values } = await fixture(fetch);
  try {
    values.amount = "25";
    await expect(submit()).rejects.toThrow(
      "Please re-enter your payment details",
    );
    expect(values).toEqual({
      name: "Example Buyer",
      amount: "25",
      payment: "pi_new",
    });
    expect(JSON.parse(fetch.mock.calls[1][1].body)).toMatchObject({
      paymentIntentClientSecret: "old",
    });
    expect(JSON.parse(fetch.mock.calls[2][1].body).values).toEqual({
      name: "Example Buyer",
      amount: "25",
      payment: "pi_old",
    });
    expect(sdk.elements.mock.lastCall?.[0].clientSecret).toBe("new");
    expect(sdk.confirm).not.toHaveBeenCalled();
  } finally {
    if (typeof cleanup === "function") cleanup();
  }
});

it("applies the latest amount to the recovered checkout after a lost response", async () => {
  const fetch = vi
    .fn()
    .mockResolvedValueOnce(Response.json({ id: "pi_old", secret: "old" }))
    .mockResolvedValueOnce(
      Response.json({
        id: "pi_recovered",
        client_secret: "recovered",
        recovered: true,
      }),
    )
    .mockResolvedValueOnce(
      Response.json({ id: "pi_latest", client_secret: "latest" }),
    );
  const { submit, cleanup, values } = await fixture(fetch);
  try {
    values.amount = "40";
    await expect(submit()).rejects.toThrow(
      "Please re-enter your payment details",
    );
    expect(fetch.mock.calls[2][0]).toBe(
      "https://example.test/stripe/intents/pi_recovered/amount?site=default",
    );
    expect(JSON.parse(fetch.mock.calls[2][1].body)).toMatchObject({
      values: { amount: "40" },
      paymentIntentClientSecret: "recovered",
    });
    expect(values.payment).toBe("pi_latest");
    expect(sdk.confirm).not.toHaveBeenCalled();
  } finally {
    if (typeof cleanup === "function") cleanup();
  }
});

it("refreshes checkout terms when checkpoint validation detects a price change", async () => {
  const fetch = vi
    .fn()
    .mockResolvedValueOnce(Response.json({ id: "pi_old", secret: "old" }))
    .mockResolvedValueOnce(Response.json({ amount: 2500 }))
    .mockResolvedValueOnce(
      Response.json({ paymentUpdateRequired: true }, { status: 409 }),
    )
    .mockResolvedValueOnce(Response.json({ restart: true }, { status: 409 }))
    .mockResolvedValueOnce(Response.json({ id: "pi_new", secret: "new" }));

  const { submit, cleanup, values } = await fixture(fetch);
  try {
    values.amount = "25";
    await expect(submit()).rejects.toThrow(
      "Please re-enter your payment details",
    );
    expect(values).toEqual({
      name: "Example Buyer",
      amount: "25",
      payment: "pi_new",
    });
    expect(fetch.mock.calls[2][0]).toBe(
      "https://example.test/stripe/checkpoint?site=default",
    );
    expect(JSON.parse(fetch.mock.calls[2][1].body)).toMatchObject({
      paymentIntentId: "pi_old",
      paymentIntentClientSecret: "old",
    });
    expect(sdk.confirm).not.toHaveBeenCalled();
  } finally {
    if (typeof cleanup === "function") cleanup();
  }
});
