import { expect, it, vi } from "vitest";

const sdk = vi.hoisted(() => ({ buttons: vi.fn() }));
vi.mock("@paypal/paypal-js", () => ({
  loadScript: vi.fn(async () => ({ Buttons: sdk.buttons })),
}));

type CheckoutButtons = {
  createOrder: () => Promise<string>;
  onApprove: (data: { orderID: string }) => Promise<void>;
};

it("preserves the classic form when restarting and retries the same PayPal confirmation", async () => {
  document.body.innerHTML = `
    <form>
      <input name="name" value="Example Buyer">
      <div data-field-type="paypal">
        <input type="hidden" name="payment" data-freeform-paypal-order>
        <div data-freeform-paypal-buttons data-config='{"integration":"test","clientId":"sandbox","sandbox":true}'></div>
      </div>
    </form>
  `;
  const form = document.querySelector("form")!;
  const nameField = form.querySelector<HTMLInputElement>('input[name="name"]')!;
  const paymentField = form.querySelector<HTMLInputElement>(
    'input[name="payment"]',
  )!;
  const triggerSubmit = vi.fn();
  Object.assign(form, { freeform: { triggerSubmit } });
  sdk.buttons.mockReturnValue({ render: vi.fn() });
  const fetch = vi
    .fn()
    .mockResolvedValueOnce(Response.json({ id: "OLD", checkoutToken: "first" }))
    .mockResolvedValueOnce(Response.json({ restart: true }, { status: 409 }))
    .mockResolvedValueOnce(
      Response.json({ id: "NEW", checkoutToken: "second" }),
    )
    .mockRejectedValueOnce(new Error("Connection lost"))
    .mockResolvedValueOnce(Response.json({ id: "NEW", status: "COMPLETED" }));
  vi.stubGlobal("fetch", fetch);
  try {
    await import("./buttons");
    document.dispatchEvent(new Event("DOMContentLoaded"));
    await vi.waitFor(() => expect(sdk.buttons).toHaveBeenCalled());
    const buttons = sdk.buttons.mock.lastCall?.[0] as CheckoutButtons;

    await buttons.createOrder();
    await buttons.onApprove({ orderID: "OLD" });
    expect(nameField.value).toBe("Example Buyer");
    expect(paymentField.value).toBe("");
    expect(triggerSubmit).not.toHaveBeenCalled();

    expect(await buttons.createOrder()).toBe("NEW");
    await buttons.onApprove({ orderID: "NEW" });
    expect(paymentField.value).toBe("");
    document
      .querySelector<HTMLButtonElement>("[data-ff-paypal-notice] button")
      ?.click();
    await vi.waitFor(() => expect(triggerSubmit).toHaveBeenCalledTimes(1));
    expect(fetch.mock.calls[3]).toEqual(fetch.mock.calls[4]);
    expect(JSON.parse(fetch.mock.calls[4][1].body).checkoutToken).toBe(
      "second",
    );
    expect(paymentField.value).toBe("NEW");
    expect(nameField.value).toBe("Example Buyer");
  } finally {
    vi.unstubAllGlobals();
    document.body.replaceChildren();
  }
});
