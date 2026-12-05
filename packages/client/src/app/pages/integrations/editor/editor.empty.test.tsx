import { QKIntegrations } from "@ff-client/queries/integrations";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { renderToStaticMarkup } from "react-dom/server";
import { MemoryRouter } from "react-router-dom";
import { expect, it, vi } from "vitest";
import type { IntegrationNotice } from "../integration-status.queries";
import { IntegrationsEmptyView } from "./editor.empty";

vi.mock("@config/freeform/freeform.config", () => ({
  default: { permissions: { integrations: "manage" } },
}));

const renderStatus = (
  saved: IntegrationNotice[],
  {
    configured = 0,
    formCounts = { configured: 0, attention: 0, upcoming: 0 },
  }: {
    configured?: number;
    formCounts?: {
      configured: number | null;
      attention: number | null;
      upcoming: number | null;
    };
  } = {},
) => {
  const client = new QueryClient();
  client.setQueryData(QKIntegrations.navigation, [
    {
      handle: "ai",
      entries: [
        {
          type: { editions: [], shortName: "OpenAIV1", type: "ai" },
          instances: Array.from({ length: configured }, (_, index) => ({
            id: String(index + 12),
            name: "OpenAI",
          })),
        },
      ],
    },
  ]);
  client.setQueryData([...QKIntegrations.all, "status"], {
    registry: {},
    saved,
  });
  client.setQueryData([...QKIntegrations.all, "provider-updates"], {
    enabled: false,
  });
  const integrationIds = (statuses: IntegrationNotice["status"][]) =>
    [
      ...new Set(
        saved
          .filter(({ status }) => statuses.includes(status))
          .map(({ id }) => id),
      ),
    ].sort((a, b) => a - b);
  client.setQueryData(
    [
      ...QKIntegrations.all,
      "affected-forms",
      {
        configured: Array.from(
          { length: configured },
          (_, index) => index + 12,
        ),
        attention: integrationIds(["retired", "unavailable"]),
        upcoming: integrationIds(["retiring", "upgrade"]),
      },
    ],
    formCounts,
  );

  const markup = renderToStaticMarkup(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <IntegrationsEmptyView />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  client.clear();

  return new DOMParser().parseFromString(markup, "text/html");
};

const notice = {
  id: 12,
  name: "OpenAI",
  provider: "OpenAI",
  path: "integrations/ai/OpenAIV1/12",
  message: "Choose a replacement model.",
};

it("shows only the all-clear banner when no notices apply", () => {
  const page = renderStatus([]);

  expect(page.querySelector("h3")).toBeNull();
  expect(page.querySelector('[role="status"]')?.textContent).toBe(
    "There are no known integration issues.",
  );
  expect(
    Array.from(
      page.querySelectorAll("dd"),
      (value) => value.firstChild?.textContent,
    ),
  ).toEqual(["0", "0", "0", "None scheduled"]);
  expect(
    Array.from(page.querySelectorAll("small"), (value) => value.textContent),
  ).toEqual(["Used by 0 forms", "0 forms affected", "0 forms affected"]);
});

it("shows affected form counts beneath their corresponding status totals", () => {
  const page = renderStatus(
    [
      { ...notice, status: "retired" },
      { ...notice, id: 13, status: "upgrade" },
    ],
    {
      configured: 3,
      formCounts: { configured: 4, attention: 2, upcoming: 1 },
    },
  );
  expect(
    Array.from(page.querySelectorAll("dt"), (value) => value.textContent),
  ).toEqual([
    "Configured integrations",
    "Needs attention",
    "Upcoming changes",
    "Next deadline",
  ]);
  const values = page.querySelectorAll("dd");
  expect(values[0].firstChild?.textContent).toBe("3");
  expect(values[0].querySelector("small")?.textContent).toBe("Used by 4 forms");
  expect(
    values[1].querySelector('button[aria-expanded="false"]')?.textContent,
  ).toBe("2 forms affected");
  expect(
    values[2].querySelector('button[aria-expanded="false"]')?.textContent,
  ).toBe("1 form affected");
});

it.each([
  ["retired", "Needs attention"],
  ["retiring", "Upcoming changes"],
] as const)(
  "shows only the matching banner for a %s model",
  (status, title) => {
    const page = renderStatus([{ ...notice, status }]);
    const headings = Array.from(page.querySelectorAll("h3"));

    expect(headings.map((heading) => heading.textContent)).toEqual([title]);
    const banner = headings[0].closest("section");
    expect(banner?.textContent).toContain(notice.message);
    expect(banner?.querySelector("a")?.getAttribute("href")).toBe(
      `/${notice.path}`,
    );
    const counts = Array.from(
      page.querySelectorAll("dd"),
      (value) => value.firstChild?.textContent,
    );
    expect(counts).toEqual(
      status === "retired"
        ? ["0", "1", "0", "None scheduled"]
        : ["0", "0", "1", "None scheduled"],
    );
  },
);

it.each([
  ["2026-12-05", "1 day left", "error"],
  ["2026-12-11", "7 days left", "error"],
  ["2026-12-18", "14 days left", "error"],
  ["2026-12-19", "15 days left", "warning"],
  ["2027-01-15", "42 days left", "warning"],
  ["2027-01-16", "43 days left", null],
])("shows the earliest deadline on %s with %s", (deadline, countdown, tone) => {
  vi.setSystemTime(new Date(2026, 11, 4, 23, 55));

  try {
    const page = renderStatus([
      { ...notice, id: 1, status: "upgrade", date: "2027-03-30" },
      { ...notice, id: 2, status: "retiring", date: "2026-12-03" },
      { ...notice, id: 3, status: "retiring", date: deadline },
      { ...notice, id: 4, status: "retiring" },
    ]);
    const date = page.querySelector(`time[datetime="${deadline}"]`);
    const card = date?.closest("div");

    expect(card?.querySelector("dt")?.textContent).toBe("Next deadline");
    expect(card?.querySelector("dd")?.textContent).toContain(countdown);
    expect(card?.getAttribute("data-tone")).toBe(tone);
    expect(date?.textContent).toContain("OpenAI on ");
  } finally {
    vi.useRealTimers();
  }
});
