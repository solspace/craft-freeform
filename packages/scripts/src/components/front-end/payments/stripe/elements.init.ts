import { dispatchCustomEvent } from "@lib/plugin/helpers/event-handling";
import type { Stripe, StripePaymentElement } from "@stripe/stripe-js";

import { generateElementOptions } from "./elements.appearance";
import config from "./elements.config";
import type { StripeAppearanceEvent } from "./elements.events";
import events from "./elements.events";
import queries from "./elements.queries";
import { isHidden } from "./elements.selectors";
import type { StripeFunctionConstructorProps } from "./elements.types";

const intentSelector = "[data-freeform-stripe-intent]";

const initializedContainers = new WeakSet<HTMLDivElement>();

export const initStripe =
  (props: StripeFunctionConstructorProps) =>
  async (container: HTMLDivElement) => {
    if (isHidden(container)) {
      return;
    }

    if (initializedContainers.has(container)) {
      return;
    }

    initializedContainers.add(container);

    const {
      site,
      fieldMapping,
      theme,
      layout,
      floatingLabels,
      integration,
      amountFields,
      storageOptInField,
      loadStripe: getStripe,
    } = config(container);
    const { elementMap, form } = props;

    const field = container.querySelector<HTMLDivElement>(
      "[data-freeform-stripe-card]",
    );
    if (!field || elementMap.has(field)) {
      return;
    }

    let stripe: Stripe;
    if (elementMap.has(field) && elementMap.get(field)?.stripe) {
      stripe = elementMap.get(field)!.stripe;
    } else {
      stripe = await getStripe();
    }

    form.freeform.disableSubmit("stripe.init");

    // Store an empty entry in the elementMap to prevent duplicate initialization
    elementMap.set(field, {
      empty: true,
      stripe,
      elements: null,
      paymentIntent: null,
    });

    field.innerHTML = "Loading...";

    queries.paymentIntents
      .create(integration, form, site)
      .then(({ data: { id, secret } }) => {
        const { elementOptions, paymentOptions } = generateElementOptions({
          theme,
          layout,
          floatingLabels,
        });

        // Dispatch an event which lets other scripts modify the appearance of the Stripe element
        const event = dispatchCustomEvent<StripeAppearanceEvent>(
          events.render.appearance,
          {
            bubbles: true,
            elementOptions,
            paymentOptions,
          },
          [field],
        );

        const intentInput =
          field.parentElement!.querySelector<HTMLInputElement>(intentSelector)!;
        const submitLock = `stripe.amount.${intentInput.name}`;
        let elements: ReturnType<Stripe["elements"]>;
        let paymentElement: StripePaymentElement | undefined;
        const mount = (intentId: string, clientSecret: string) => {
          paymentElement?.destroy();
          elements = stripe.elements({ ...event.elementOptions, clientSecret });
          paymentElement = elements.create("payment", event.paymentOptions);
          paymentElement.mount(field);
          paymentElement.on("change", (event) => {
            elementMap.get(field).empty = event.empty && !event.complete;
          });

          intentInput.value = intentId;
          elementMap.set(field, {
            empty: true,
            elements,
            stripe,
            refreshPayment: () => updateAmount(intentInput.name),
            paymentIntent: { id: intentId, secret: clientSecret },
          });
        };

        const retryButton = document.createElement("button");
        retryButton.type = "button";
        retryButton.textContent = "Retry payment update";
        let pending = Promise.resolve();
        let latestUpdate = 0;

        const updateAmount = (handle: string) => {
          const update = ++latestUpdate;
          form.freeform.disableSubmit(submitLock);
          pending = pending.then(async () => {
            retryButton.remove();
            try {
              // A lost response can leave the browser pointing at an older
              // intent. Recover its replacement, then reapply the current values.
              for (;;) {
                const intent = elementMap.get(field).paymentIntent;
                const updated = await queries.paymentIntents
                  .updateAmount(
                    integration,
                    form,
                    intent.id,
                    intent.secret,
                    site,
                  )
                  .catch(async (error) => {
                    if (!error?.response?.data?.restart) {
                      throw error;
                    }
                    const { data } = await queries.paymentIntents.create(
                      integration,
                      form,
                      site,
                    );
                    return {
                      id: data.id,
                      client_secret: data.secret,
                      recovered: false,
                    };
                  });
                if (updated.id && updated.client_secret) {
                  mount(updated.id, updated.client_secret);
                  if (updated.recovered) {
                    continue;
                  }
                } else {
                  const { error } = await elements.fetchUpdates();
                  if (error) {
                    throw new Error(error.message);
                  }
                }
                break;
              }
              if (update === latestUpdate) {
                form.freeform.enableSubmit(submitLock);
              }
            } catch (error) {
              const errors = error?.response?.data?.errors ?? [
                error?.response?.data?.message ??
                  "Could not update payment amount.",
              ];
              if (handle === intentInput.name) {
                form.freeform._renderFormErrors(errors);
              } else {
                form.freeform._renderFieldErrors({ [handle]: errors });
              }
              retryButton.onclick = () => updateAmount(handle);
              field.after(retryButton);
            }
          });
          return pending;
        };
        mount(id, secret);

        for (const handle of amountFields) {
          const input =
            form.elements.namedItem(handle) ??
            form.elements.namedItem(`${handle}[]`);
          const inputs =
            input instanceof RadioNodeList ? Array.from(input) : [input];
          inputs.forEach((input) => {
            input?.addEventListener("change", () => {
              void updateAmount(handle);
            });
          });
        }

        // Listen for changes to any mapped fields which affect the Customer
        const hasCustomMapping = fieldMapping.some(
          ({ target }) => target === undefined,
        );
        const listener = () => {
          void pending
            .then(() => {
              const intent = elementMap.get(field).paymentIntent;
              return queries.customers.update({
                integration,
                form,
                paymentIntentId: intent.id,
                secret: intent.secret,
                site,
              });
            })
            .catch(() => {
              // A later field change can retry the customer update.
            });
        };

        // If there's a custom mapping present, we need to listen to all input changes
        if (hasCustomMapping) {
          const allFields = form.querySelectorAll<HTMLInputElement>(
            'input:not([type="hidden"]), select, textarea',
          );

          allFields.forEach((field) => {
            field.addEventListener("change", listener);
          });
        } else {
          fieldMapping.forEach(({ target }) => {
            (
              form.elements.namedItem(target) as HTMLInputElement
            )?.addEventListener("change", listener);
          });
        }
      })
      .catch((error) => {
        initializedContainers.delete(container);
        elementMap.delete(field);
        field.textContent =
          error?.response?.data?.errors?.join(" ") ??
          error?.response?.data?.message ??
          "Could not load payment element.";

        const errors: Record<string, string[]> = {};
        amountFields.forEach((handle) => {
          errors[handle] = error?.response?.data?.errors ?? [
            error?.response?.data?.message ?? "Enter a valid payment amount.",
          ];
        });

        form.freeform._renderFieldErrors(errors);

        const executeOnce = () => {
          amountFields.forEach((handle) => {
            const input =
              form.elements.namedItem(handle) ??
              form.elements.namedItem(`${handle}[]`);
            const inputs =
              input instanceof RadioNodeList ? Array.from(input) : [input];
            inputs.forEach((input) => {
              if (input) {
                form.freeform._removeMessageFrom(
                  input as HTMLInputElement,
                  true,
                );
              }
            });
          });
          initStripe(props)(container);

          amountInputs.forEach((input) => {
            input.removeEventListener("change", executeOnce);
          });
        };

        const recoveryFields = [
          ...new Set([
            ...amountFields,
            ...(storageOptInField ? [storageOptInField] : []),
          ]),
        ];
        const amountInputs = recoveryFields.flatMap((handle) => {
          const input =
            form.elements.namedItem(handle) ??
            form.elements.namedItem(`${handle}[]`);
          return input instanceof RadioNodeList
            ? Array.from(input)
            : input
              ? [input]
              : [];
        });
        amountInputs.forEach((input) => {
          input.addEventListener("change", executeOnce);
        });
      })
      .finally(() => {
        form.freeform.enableSubmit("stripe.init");
      });
  };
