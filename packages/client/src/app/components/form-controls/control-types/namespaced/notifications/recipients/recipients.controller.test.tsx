import type { Recipient } from "@ff-client/types/notifications";
import { act, useState } from "react";
import { createRoot } from "react-dom/client";
import { expect, it, vi } from "vitest";

import { RecipientsController } from "./recipients.controller";

vi.mock("@ff-client/utils/translations", () => ({
  default: (text: string) => text,
}));

it("keeps the mapping add button on the last recipient and focuses each new input", () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const host = document.createElement("div");
  document.body.append(host);
  const root = createRoot(host);

  const Fixture = () => {
    const [recipients, setRecipients] = useState<Recipient[]>([]);
    return (
      <RecipientsController
        value={recipients}
        onChange={setRecipients}
        inlineAdd
      />
    );
  };

  const addButtons = () =>
    host.querySelectorAll<HTMLButtonElement>(
      'button[aria-label="Add a recipient"]',
    );

  try {
    act(() => root.render(<Fixture />));
    expect(addButtons()).toHaveLength(1);

    for (const count of [1, 2, 3]) {
      act(() => addButtons()[0].click());
      const inputs = host.querySelectorAll("input");
      expect(inputs).toHaveLength(count);
      expect(document.activeElement).toBe(inputs[count - 1]);
      expect(addButtons()).toHaveLength(1);
      expect(addButtons()[0].closest("li")).toBe(
        inputs[count - 1].closest("li"),
      );
    }
  } finally {
    act(() => root.unmount());
    host.remove();
    vi.unstubAllGlobals();
  }
});
