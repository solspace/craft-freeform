import { act } from "react";
import { createRoot } from "react-dom/client";
import { expect, it, vi } from "vitest";

import { TokenInput } from "./token-input";

vi.mock("@ff-client/utils/translations", () => ({
  default: (text: string) => text,
}));

class TestCombobox extends HTMLElement {
  value: string[] = [];
  options: { label: string; value: string }[] = [];
  multiple = false;
  requireOptionMatch = false;
}

it("loads stored selections and reports changes to the native multi-value control", () => {
  if (!customElements.get("craft-combobox")) {
    customElements.define("craft-combobox", TestCombobox);
  }

  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const host = document.createElement("div");
  document.body.append(host);
  const root = createRoot(host);
  const onChange = vi.fn();
  const options = [{ value: "billing", label: "Billing" }];

  try {
    act(() =>
      root.render(
        <TokenInput
          value='["billing","General, other"]'
          options={options}
          onChange={onChange}
        />,
      ),
    );
    const picker = host.querySelector<TestCombobox>("craft-combobox");
    expect(picker.multiple).toBe(true);
    expect(picker.requireOptionMatch).toBe(true);
    expect(picker.value).toEqual(["billing", "General, other"]);
    expect(picker.options).toEqual(options);

    picker.value = ["General, other"];
    act(() => picker.dispatchEvent(new Event("change", { bubbles: true })));
    expect(onChange).toHaveBeenCalledWith(["General, other"]);

    act(() =>
      root.render(
        <TokenInput value="billing, general" allowCustom onChange={onChange} />,
      ),
    );
    expect(picker.requireOptionMatch).toBe(false);
    expect(picker.value).toEqual(["billing", "general"]);
  } finally {
    act(() => root.unmount());
    host.remove();
    vi.unstubAllGlobals();
  }
});
