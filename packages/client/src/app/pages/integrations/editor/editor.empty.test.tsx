import { QKIntegrations } from "@ff-client/queries/integrations";
import { replace } from "@ff-client/utils/translations";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { renderToStaticMarkup } from "react-dom/server";
import { MemoryRouter } from "react-router-dom";
import { expect, it, vi } from "vitest";
import type { IntegrationNotice } from "../integration-status.queries";
import { Sidebar } from "../sidebar/sidebar";
import { IntegrationsEmptyView } from "./editor.empty";

vi.mock("@config/freeform/freeform.config", () => ({
  default: {
    editions: { edition: "pro" },
    permissions: { integrations: "manage" },
  },
}));

const renderStatus = (
  saved: IntegrationNotice[],
  {
    configured = 0,
    location = "/",
    formCounts = { configured: 0, attention: 0, upcoming: 0 },
    connectionCheckStatus = "authorized",
    connectionErrorSince,
    sidebarOnly = false,
  }: {
    configured?: number;
    location?: string;
    connectionCheckStatus?: "awaiting" | "authorized" | "error";
    connectionErrorSince?: number;
    sidebarOnly?: boolean;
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
          type: {
            editions: [],
            name: "OpenAI",
            shortName: "OpenAIV1",
            type: "ai",
          },
          instances: Array.from({ length: configured }, (_, index) => ({
            id: String(index + 12),
            name: "OpenAI",
            connectionCheckStatus,
            hasConnectionError: connectionCheckStatus === "error",
            connectionErrorSince,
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

  client.setQueryData(
    [
      ...QKIntegrations.all,
      "affected-form-list",
      integrationIds(["retired", "unavailable"]),
    ],
    [{ id: 123, name: "Contact", site: null, integrations: [12] }],
  );

  const markup = renderToStaticMarkup(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[location]}>
        {sidebarOnly ? <Sidebar /> : <IntegrationsEmptyView />}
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

it("counts both severities once per integration in a single sidebar badge", () => {
  const page = renderStatus(
    [
      { ...notice, status: "retired" },
      { ...notice, status: "retiring" },
      { ...notice, id: 13, status: "upgrade" },
    ],
    { configured: 1, connectionCheckStatus: "error", sidebarOnly: true },
  );

  const badges = page.querySelectorAll('a[href="/integrations"] [title]');
  expect(badges).toHaveLength(1);
  expect(badges[0]?.tagName).toBe("CRAFT-BADGE");
  expect(badges[0]?.getAttribute("fill")).toBe("danger");
  expect(badges[0]?.textContent).toBe("2");
  expect(badges[0]?.getAttribute("title")).toBe(
    "1 Needs attention · 2 Upcoming changes",
  );
});

it("shows upcoming changes in the sidebar while unchecked connections stay neutral", () => {
  const options = {
    configured: 1,
    connectionCheckStatus: "awaiting" as const,
    sidebarOnly: true,
  };
  const page = renderStatus([{ ...notice, status: "retiring" }], options);

  const badges = page.querySelectorAll('a[href="/integrations"] [title]');
  expect(badges).toHaveLength(1);
  expect(badges[0]?.getAttribute("title")).toBe("1 Upcoming change");
  expect(badges[0]?.getAttribute("fill")).toBe("warning");
  expect(badges[0]?.textContent).toBe("1");
  expect(
    renderStatus([], options).querySelector('a[href="/integrations"] [title]'),
  ).toBeNull();
});

it("shows summary cards without tabs when no notices apply", () => {
  const page = renderStatus([]);

  expect(page.querySelector('[role="status"]')).toBeNull();
  expect(page.querySelector("h3")).toBeNull();
  expect(page.querySelector('[role="tab"]')).toBeNull();
  expect(page.querySelector('[role="tabpanel"]')).toBeNull();
  expect(
    page.querySelector('a[href*="?notice=integration-notice-"]'),
  ).toBeNull();
  expect(
    Array.from(page.querySelectorAll("dt"), (label) => label.textContent),
  ).toEqual(["Configured integrations", "Need attention", "Upcoming changes"]);
  expect(
    Array.from(
      page.querySelectorAll("dd, .ff-status-tab-value"),
      (value) => value.firstChild?.textContent,
    ),
  ).toEqual(["0", "0", "0"]);
  expect(
    Array.from(page.querySelectorAll("small"), (value) => value.textContent),
  ).toEqual(["Used by 0 forms", "0 forms affected", "0 forms affected"]);
});

it("confirms when configured integrations have no known issues", () => {
  const page = renderStatus([], { configured: 3 });

  expect(page.querySelector('[role="status"]')?.textContent).toBe(
    "Freeform hasn’t flagged any issues or upcoming changes for this installation’s integrations.",
  );
  expect(page.querySelector('[role="tablist"]')).toBeNull();
});

it("lists unchecked connections instead of confirming their status", () => {
  const page = renderStatus([], {
    configured: 1,
    connectionCheckStatus: "awaiting",
  });

  expect(page.querySelector("#integration-checks-heading")?.textContent).toBe(
    "Awaiting check 1",
  );
  expect(page.querySelector("summary")?.textContent).toBe("Show connections");
  expect(page.querySelector("details a")?.getAttribute("href")).toContain(
    "/12",
  );
  expect(page.querySelector('[role="status"]')).toBeNull();
});

it("shows when a recorded connection error first needed attention", () => {
  const page = renderStatus([], {
    configured: 1,
    connectionCheckStatus: "error",
    connectionErrorSince: 1796587200,
  });

  const started = page.querySelector('[role="tabpanel"] time');
  expect(started?.getAttribute("datetime")).toBe("2026-12-06T20:00:00.000Z");
  expect(started?.textContent).toContain("Identified on");
  expect(page.querySelector('[role="status"]')).toBeNull();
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
  expect(page.querySelector('[role="status"]')).toBeNull();
  expect(
    Array.from(
      page.querySelectorAll("dt, .ff-status-tab-label"),
      (value) => value.textContent,
    ),
  ).toEqual(["Configured integrations", "Needs attention", "Upcoming change"]);
  const values = page.querySelectorAll("dd, .ff-status-tab-value");
  expect(values[0].firstChild?.textContent).toBe("3");
  const details = Array.from(page.querySelectorAll("small"));
  expect(details[0].textContent).toBe("Used by 4 forms");
  expect(details[1].textContent).toBe("2 forms affected");
  expect(details[2].textContent).toBe("1 form affected");
  expect(
    page.querySelector(
      '[role="tab"][aria-selected="true"] .ff-status-tab-label',
    )?.textContent,
  ).toBe("Needs attention");
  const panel = page.querySelector('[role="tabpanel"]:not([hidden])');
  expect(panel?.textContent).toContain(notice.message);
  expect(panel?.querySelector("table")?.textContent).toContain("Contact");
  expect(page.querySelectorAll('[role="tabpanel"]:not([hidden])')).toHaveLength(
    1,
  );
});

it("pluralizes the card titles based on each integration count", () => {
  const page = renderStatus(
    [
      { ...notice, status: "retired" },
      { ...notice, id: 13, status: "retired" },
      { ...notice, id: 14, status: "retiring" },
      { ...notice, id: 15, status: "upgrade" },
    ],
    { configured: 1 },
  );

  expect(
    Array.from(
      page.querySelectorAll("dt, .ff-status-tab-label"),
      (label) => label.textContent,
    ),
  ).toEqual(["Configured integration", "Need attention", "Upcoming changes"]);
});

it.each([
  ["retired", "Needs attention"],
  ["retiring", "Upcoming change"],
] as const)("defaults to the matching tab for a %s model", (status, title) => {
  const page = renderStatus([{ ...notice, status }]);
  expect(
    page.querySelector(
      '[role="tab"][aria-selected="true"] .ff-status-tab-label',
    )?.textContent,
  ).toBe(title);
  const banner = page.querySelector('[role="tabpanel"]:not([hidden])');
  expect(banner?.textContent).toContain(notice.message);
  expect(
    banner
      ?.querySelector('a[aria-label="Review OpenAI"]')
      ?.getAttribute("href"),
  ).toBe(`/${notice.path}`);
  const counts = Array.from(
    page.querySelectorAll("dd, .ff-status-tab-value"),
    (value) => value.firstChild?.textContent,
  );
  expect(counts).toEqual(
    status === "retired" ? ["0", "1", "0"] : ["0", "0", "1"],
  );
});

it("keeps the deadline time element in the position specified by the translation", () => {
  vi.setSystemTime(new Date(2026, 11, 4, 12));
  vi.stubGlobal("Craft", {
    t: (
      _category: string,
      message: string,
      params: Parameters<typeof replace>[1],
    ) =>
      replace(
        message === "Next deadline: {provider} {countdown}"
          ? "{countdown} — {provider}"
          : message,
        params,
      ),
  });

  try {
    const date = "2026-12-09";
    const page = renderStatus([{ ...notice, status: "retiring", date }]);
    const deadline = page.querySelector('a[href*="notice="]');

    expect(deadline?.textContent).toBe("in 5 days — OpenAI");
    expect(deadline?.querySelector("time")?.getAttribute("datetime")).toBe(
      date,
    );
  } finally {
    vi.unstubAllGlobals();
    vi.useRealTimers();
  }
});

it.each([
  ["2026-12-04", "today", "error"],
  ["2026-12-05", "tomorrow", "error"],
  ["2026-12-11", "in 7 days", "error"],
  ["2026-12-18", "in 14 days", "error"],
  ["2026-12-19", "in 15 days", "warning"],
  ["2027-01-15", "in 42 days", "warning"],
  ["2027-01-16", "in 43 days", null],
])("links to the earliest deadline on %s", (deadline, countdown, tone) => {
  vi.setSystemTime(new Date(2026, 11, 4, 23, 55));

  try {
    const anchor = `integration-notice-3-retiring-${deadline}`;
    const location = `/integrations?notice=${anchor}`;
    const page = renderStatus(
      [
        { ...notice, id: 1, status: "upgrade", date: "2027-03-30" },
        { ...notice, id: 2, status: "retiring", date: "2026-12-03" },
        { ...notice, id: 3, status: "retiring", date: deadline },
        { ...notice, id: 3, status: "retiring", date: "2027-04-10" },
        { ...notice, id: 4, status: "retiring" },
        { ...notice, id: 5, status: "retired" },
      ],
      { location },
    );
    const link = page.querySelector(`a[href="${location}"]`);
    const panel = page.querySelector("#integration-status-panel-upcoming");
    const target = panel?.querySelector(`#${anchor}`);

    expect(link?.textContent).toBe(`Next deadline: OpenAI ${countdown}`);
    expect(link?.getAttribute("data-tone")).toBe(tone);
    expect(link?.querySelector("time")?.getAttribute("datetime")).toBe(
      deadline,
    );
    expect(panel?.hasAttribute("hidden")).toBe(false);
    expect(target?.querySelector("time")?.getAttribute("datetime")).toBe(
      deadline,
    );
    expect(target?.getAttribute("tabindex")).toBe("-1");
  } finally {
    vi.useRealTimers();
  }
});
