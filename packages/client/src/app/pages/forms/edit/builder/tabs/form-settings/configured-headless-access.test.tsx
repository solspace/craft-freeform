import { renderToStaticMarkup } from "react-dom/server";
import { expect, it } from "vitest";
import { ConfiguredHeadlessAccess } from "./configured-headless-access";

const label = "Public Headless Access";

it.each([
  { loading: false, submitting: false, expected: [[label, "false"]] },
  { loading: true, submitting: true, expected: [[label, "true"]] },
  {
    loading: true,
    submitting: false,
    expected: [
      ["Headless Form Viewing", "true"],
      ["Headless Submissions", "false"],
    ],
  },
  {
    loading: false,
    submitting: true,
    expected: [
      ["Headless Form Viewing", "false"],
      ["Headless Submissions", "true"],
    ],
  },
])(
  "shows the read-only controls for $loading/$submitting",
  ({ loading, submitting, expected }) => {
    const container = document.createElement("div");
    container.innerHTML = renderToStaticMarkup(
      <ConfiguredHeadlessAccess
        label={label}
        exposeManifest={loading}
        allowSubmit={submitting}
      />,
    );
    const switches = Array.from(container.querySelectorAll('[role="switch"]'));

    expect(
      switches.map((element) => [
        element.getAttribute("aria-label"),
        element.getAttribute("aria-checked"),
      ]),
    ).toEqual(expected);
    expect(
      switches.every(
        (element) => element.getAttribute("aria-disabled") === "true",
      ),
    ).toBe(true);
  },
);
