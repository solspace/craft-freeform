// @vitest-environment jsdom
import type { FieldMountContext } from "@solspace/freeform-core";
import { afterEach, describe, expect, it, vi } from "vitest";
import { createPayPalPaymentExtension } from "./index.js";

const sdk = vi.hoisted(() => ({ buttons: vi.fn() }));
vi.mock("@paypal/paypal-js", () => ({
  loadScript: vi.fn(async () => ({ Buttons: sdk.buttons })),
}));

type CheckoutButtons = {
  createOrder: () => Promise<string>;
  onApprove: (data: { orderID: string }) => Promise<void>;
};

async function mount() {
  const element = document.createElement("div");
  const values = { name: "Example Buyer", donation: "12" };
  const setValue = vi.fn();
  const requestSubmit = vi.fn();
  sdk.buttons.mockReturnValue({ render: vi.fn() });
  const context = {
    element,
    setValue,
    requestSubmit,
    getValues: () => values,
    baseUrl: "https://example.test",
    field: {
      type: "paypal",
      frontend: {
        config: {
          clientId: "test",
          integration: "checkout",
          orderUrl: "/paypal/orders",
        },
      },
    },
  } as unknown as FieldMountContext;
  await createPayPalPaymentExtension().mount?.(context);
  const buttons = sdk.buttons.mock.lastCall?.[0] as CheckoutButtons;
  return { buttons, element, values, setValue, requestSubmit };
}

afterEach(() => {
  vi.unstubAllGlobals();
  vi.clearAllMocks();
});

describe("PayPal checkout recovery", () => {
  it("preserves form values when the PayPal step needs to restart", async () => {
    const fetch = vi
      .fn()
      .mockResolvedValueOnce(
        Response.json({ id: "OLD", checkoutToken: "first" }),
      )
      .mockResolvedValueOnce(Response.json({ restart: true }, { status: 409 }))
      .mockResolvedValueOnce(
        Response.json({ id: "NEW", checkoutToken: "second" }),
      );
    vi.stubGlobal("fetch", fetch);
    const { buttons, element, values, setValue, requestSubmit } = await mount();

    await buttons.createOrder();
    expect(setValue).not.toHaveBeenCalled();
    await buttons.onApprove({ orderID: "OLD" });
    expect(setValue).toHaveBeenCalledExactlyOnceWith("");
    expect(requestSubmit).not.toHaveBeenCalled();
    expect(
      element.querySelector("[data-freeform-paypal-buttons]"),
    ).not.toHaveProperty("hidden", true);
    expect(element.textContent).toContain("Your form values are still here.");
    expect(await buttons.createOrder()).toBe("NEW");
    expect(JSON.parse(fetch.mock.calls[2][1].body)).toEqual({ values });
  });

  it("retries the same order and proof after a lost confirmation", async () => {
    const fetch = vi
      .fn()
      .mockResolvedValueOnce(
        Response.json({ id: "ORDER", checkoutToken: "proof" }),
      )
      .mockRejectedValueOnce(new Error("Timed out"))
      .mockResolvedValueOnce(
        Response.json({ id: "ORDER", status: "COMPLETED" }),
      );
    vi.stubGlobal("fetch", fetch);
    const { buttons, element, setValue, requestSubmit } = await mount();

    await buttons.createOrder();
    await buttons.onApprove({ orderID: "ORDER" });
    expect(
      element.querySelector("[data-freeform-paypal-buttons]"),
    ).toHaveProperty("hidden", true);
    expect(setValue).not.toHaveBeenCalled();
    element
      .querySelector<HTMLButtonElement>("[data-ff-paypal-notice] button")
      ?.click();
    await vi.waitFor(() => expect(requestSubmit).toHaveBeenCalledTimes(1));
    expect(fetch.mock.calls[1]).toEqual(fetch.mock.calls[2]);
    expect(JSON.parse(fetch.mock.calls[2][1].body).checkoutToken).toBe("proof");
    expect(setValue).toHaveBeenCalledExactlyOnceWith("ORDER");
  });
});
