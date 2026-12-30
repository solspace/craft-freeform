import {
  PropertyType,
  type TextareaProperty,
} from "@ff-client/types/properties";
import { act } from "react";
import { createRoot } from "react-dom/client";
import { expect, it, vi } from "vitest";
import { FieldComponent } from "./field-component";

const state = vi.hoisted(() => ({
  admin: { canChangeAdminSettings: true },
  form: { isNew: false },
  settings: {
    successBehavior: "redirect-return-url",
    returnUrl: "",
    returnUrlAllowedOrigins: "",
  },
  errors: {} as Record<string, Record<string, string[]>>,
}));

const originProperty: TextareaProperty = {
  type: PropertyType.Textarea,
  handle: "returnUrlAllowedOrigins",
  label: "Allowed Return URL Origins",
  flags: ["admin-sensitive"],
  rows: 2,
};

vi.mock("@components/form-controls", () => ({
  FormComponent: ({
    property,
    value,
  }: {
    property: typeof originProperty;
    value: string;
  }) => (
    <textarea
      aria-label={property.label}
      defaultValue={value}
      readOnly={property.flags?.includes("as-readonly-in-instance")}
      data-read-only-badge={property.flags?.includes("read-only-badge")}
      data-read-only-message={property.readOnlyMessage}
    />
  ),
}));
vi.mock("@config/freeform/freeform.config", () => ({
  default: { metadata: { freeform: state.admin } },
}));
vi.mock("@editor/store", () => ({ useAppDispatch: () => vi.fn() }));
vi.mock("@editor/store/hooks/value-update-generator", () => ({
  useValueUpdateGenerator: () => () => vi.fn(),
}));
vi.mock("@editor/store/slices/form", () => ({ formActions: {} }));
vi.mock("@editor/store/slices/form/form.selectors", () => ({
  formSelectors: {
    current: () => state.form,
    errors: () => state.errors,
    settings: { one: () => () => state.settings },
  },
}));
vi.mock("@editor/store/slices/translations/translations.hooks", () => ({
  useTranslations: () => ({
    getTranslation: (_handle: string, value: unknown) => value,
  }),
}));
vi.mock("@ff-client/queries/forms", () => ({
  useQueryFormSettings: () => ({
    data: [{ handle: "behavior", properties: [originProperty] }],
  }),
}));
vi.mock("react-redux", () => ({
  useSelector: (select: () => unknown) => select(),
}));
vi.mock("./configured-headless-access", () => ({
  ConfiguredHeadlessAccess: () => null,
}));

it("shows origins when needed or configured and makes them read-only for non-admins", async () => {
  const fixed = "https://events.example/thanks/{{ form.handle }}";
  const dynamic = "https://{{ form.handle }}.example/thanks";
  const inspect = vi.fn(async (source: string) =>
    source === dynamic ? [{ line: 1, message: "Twig chooses the host." }] : [],
  );
  vi.useFakeTimers();
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  vi.stubGlobal("FreeformTwigDiagnostics", { inspect });

  const container = document.createElement("div");
  const root = createRoot(container);
  const render = async (returnUrl: string, origins = "") => {
    state.settings.returnUrl = returnUrl;
    state.settings.returnUrlAllowedOrigins = origins;
    await act(async () =>
      root.render(
        <FieldComponent namespace="behavior" property={originProperty} />,
      ),
    );
  };
  const textarea = () => container.querySelector("textarea");
  const visible = () => textarea() !== null;
  const inspectDraft = async () => {
    await act(async () => vi.advanceTimersByTimeAsync(450));
  };

  try {
    await render(fixed);
    await inspectDraft();
    expect(visible()).toBe(false);

    await render(dynamic);
    await inspectDraft();
    expect(inspect).toHaveBeenLastCalledWith(dynamic, "return-url-origins");
    expect(visible()).toBe(true);

    await render("/thank-you");
    expect(visible()).toBe(false);
    await render(fixed, "https://events.example");
    expect(visible()).toBe(true);
    expect(textarea()?.readOnly).toBe(false);
    expect(textarea()?.dataset.readOnlyMessage).toBeUndefined();

    for (const behavior of [
      "reload",
      "load-success-template",
      "redirect-entry",
    ]) {
      state.settings.successBehavior = behavior;
      await render(dynamic, "https://events.example");
      expect(visible()).toBe(false);
    }
    state.settings.successBehavior = "redirect-return-url";
    await render(dynamic, "https://events.example");
    expect(textarea()?.value).toBe("https://events.example");

    state.admin.canChangeAdminSettings = false;
    await render(dynamic, "https://events.example");
    expect(textarea()?.readOnly).toBe(true);
    expect(textarea()?.dataset.readOnlyBadge).toBe("true");
    expect(textarea()?.dataset.readOnlyMessage).toBe(
      "Only admins can edit this list. Ask an admin if you need to add or remove a website.",
    );

    await render(dynamic);
    await inspectDraft();
    expect(textarea()?.readOnly).toBe(true);
    await render(fixed);
    await inspectDraft();
    expect(visible()).toBe(false);

    state.admin.canChangeAdminSettings = true;
    state.errors = {
      behavior: { returnUrlAllowedOrigins: ["Enter an origin."] },
    };
    await render(dynamic);
    expect(visible()).toBe(true);
  } finally {
    await act(async () => root.unmount());
    vi.unstubAllGlobals();
    vi.useRealTimers();
  }
});
