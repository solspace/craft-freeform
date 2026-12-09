import { QKIntegrations } from "@ff-client/queries/integrations";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { renderToStaticMarkup } from "react-dom/server";
import { MemoryRouter } from "react-router-dom";
import { expect, it } from "vitest";
import type { AffectedForm } from "../integration-status.queries";
import { StatusTable } from "./editor.status-table";

const renderTable = (forms: AffectedForm[] | null) => {
  const client = new QueryClient();
  client.setQueryData(
    [...QKIntegrations.all, "affected-form-list", [1, 2, 3]],
    forms,
  );
  const markup = renderToStaticMarkup(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <StatusTable
          integrationIds={[1, 2, 3]}
          entries={[
            {
              id: 1,
              name: "HubSpot",
              connectionError: true,
              message: "Invalid access token.",
              path: "/hubspot",
            },
            {
              id: 1,
              name: "HubSpot",
              message: "Upcoming API changes",
              path: "/hubspot",
              source: "https://example.com/notice",
              date: "2027-03-30",
              status: "upgrade",
            },
            {
              id: 2,
              name: "OpenAI",
              message: "Model retirement",
              path: "/openai",
            },
            {
              id: 3,
              name: "Pipedrive",
              connectionError: true,
              message: "",
              path: "/pipedrive",
            },
          ]}
        />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  client.clear();

  return new DOMParser().parseFromString(markup, "text/html");
};

it("shows one row per integration with three form links and the remaining count", () => {
  const page = renderTable([
    { id: 10, name: "Contact", site: null, integrations: [1, 2] },
    { id: 11, name: "Feedback", site: "en", integrations: [1] },
    { id: 12, name: "Newsletter", site: null, integrations: [1] },
    ...Array.from(
      { length: 17 },
      (_, index): AffectedForm => ({
        id: 13 + index,
        name: `Signup ${index + 1}`,
        site: null,
        integrations: [1],
      }),
    ),
  ]);

  expect(
    Array.from(
      page.querySelectorAll("thead th"),
      (header) => header.textContent,
    ),
  ).toEqual(["Integration", "Details", "Affected forms", "Actions"]);
  const rows = Array.from(page.querySelectorAll("tbody tr"));
  expect(rows.map((row) => row.querySelector("th")?.textContent)).toEqual([
    "HubSpot",
    "OpenAI",
    "Pipedrive",
  ]);

  const [hubspotDetails, hubspotForms, hubspotActions] =
    rows[0].querySelectorAll("td");
  const connectionLabel = hubspotDetails.querySelector("span");
  expect(connectionLabel?.textContent).toBe("Connection error");
  expect(connectionLabel?.nextSibling?.textContent).toBe(
    ". Invalid access token.",
  );
  expect(rows[2].querySelector("td")?.textContent).toBe("Connection error");
  expect(hubspotDetails.textContent).toContain("Upcoming API changes");
  expect(hubspotDetails.querySelector("time")?.getAttribute("datetime")).toBe(
    "2027-03-30",
  );
  expect(hubspotForms.textContent).toBe(
    "Contact, Feedback, Newsletter and 17 more",
  );
  expect(
    Array.from(hubspotForms.querySelectorAll("a"), (form) =>
      form.getAttribute("href"),
    ),
  ).toEqual(["/forms/10", "/forms/11?site=en", "/forms/12"]);
  expect(hubspotActions.querySelectorAll("a")).toHaveLength(2);
  expect(rows[1].querySelectorAll("td")[1].textContent).toBe("Contact");
  expect(rows[2].querySelectorAll("td")[1].textContent).toBe("None");
});

it("distinguishes inaccessible form data from an integration with no affected forms", () => {
  const page = renderTable(null);
  expect(
    page.querySelectorAll("tbody td:nth-of-type(2) small")[0].textContent,
  ).toBe("Affected forms are unavailable.");
});
