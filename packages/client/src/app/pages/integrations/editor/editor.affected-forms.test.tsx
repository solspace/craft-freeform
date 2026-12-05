import { QKIntegrations } from "@ff-client/queries/integrations";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { renderToStaticMarkup } from "react-dom/server";
import { MemoryRouter } from "react-router-dom";
import { expect, it } from "vitest";
import { AffectedForms } from "./editor.affected-forms";

it("lists each form's own flagged integrations and their dates", () => {
  const client = new QueryClient();
  client.setQueryData(
    [...QKIntegrations.all, "affected-form-list", [1, 2]],
    [
      { id: 10, name: "Contact", site: null, integrations: [1] },
      { id: 11, name: "Signup", site: "en", integrations: [1, 2] },
    ],
  );

  const markup = renderToStaticMarkup(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <AffectedForms
          group="upcoming"
          integrationIds={[1, 2]}
          iconsById={
            new Map([
              ["2", '<svg viewBox="0 0 16 16"><path d="M0 0h16v16z"/></svg>'],
            ])
          }
          integrations={[
            { id: 1, name: "HubSpot", date: "2027-03-30", status: "upgrade" },
            {
              id: 2,
              name: "OpenAI",
              model: "o3",
              date: "2026-12-11",
              status: "retiring",
            },
          ]}
        />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  client.clear();
  const page = new DOMParser().parseFromString(markup, "text/html");
  const [contact, signup] = page.querySelectorAll("tbody");

  expect(contact.querySelector("a")?.getAttribute("href")).toBe("/forms/10");
  expect(contact.querySelector("time")?.getAttribute("datetime")).toBe(
    "2027-03-30",
  );
  expect(contact.querySelector("time")?.textContent).toMatch(/^\(.+\)$/);
  expect(contact.querySelector("time")?.previousElementSibling?.tagName).toBe(
    "SPAN",
  );
  expect(contact.textContent).not.toContain("OpenAI");
  expect(signup.querySelector("a")?.getAttribute("href")).toBe(
    "/forms/11?site=en",
  );
  expect(signup.querySelector("th")?.getAttribute("rowspan")).toBe("2");
  const openAiRow = signup
    .querySelector('[datetime="2026-12-11"]')
    ?.closest("tr");
  const hubSpotRow = signup
    .querySelector('[datetime="2027-03-30"]')
    ?.closest("tr");
  expect(openAiRow?.querySelector("td")?.textContent).toBe("OpenAI o3");
  expect(openAiRow?.querySelector('[aria-hidden="true"] svg')).not.toBeNull();
  expect(hubSpotRow?.querySelector("td")?.textContent).toBe("HubSpot");
});
