import type { FormSettingNamespace } from "@ff-client/types/forms";
import type { Property } from "@ff-client/types/properties";
import { act } from "react";
import { createRoot } from "react-dom/client";
import { expect, it, vi } from "vitest";
import { SettingsEditor } from "./settings.editor";

const fixture = vi.hoisted(() => ({
  section: "general",
  usageLoaded: false,
  stats: vi.fn(),
  usage: vi.fn(),
}));
vi.mock("react-router-dom", () => ({
  useParams: () => ({ sectionHandle: fixture.section }),
  useResolvedPath: () => ({ pathname: "/settings" }),
}));
vi.mock("@editor/store", () => ({ useAppSelector: () => 12 }));
vi.mock("@ff-client/queries/notifications", () => ({
  useQueryNotificationTypes: () => ({}),
}));
vi.mock("@ff-client/queries/forms", () => ({
  useQueryFormStats: fixture.stats,
  useQueryFormUsage: fixture.usage,
  useQueryFormSettings: () => ({
    data: [
      {
        handle: "general",
        sections: [
          { handle: "general", label: "General" },
          { handle: "advanced-twig", label: "Advanced Twig" },
        ],
        properties: [
          {
            handle: "allowLegacyHtmlBlockTwig",
            section: "advanced-twig",
            visible: true,
          },
        ],
      },
      {
        handle: "behavior",
        sections: [],
        properties: [
          {
            handle: "allowAdvancedSaveRedirectTwig",
            section: "advanced-twig",
            visible: true,
          },
        ],
      },
    ],
  }),
}));
vi.mock("@components/breadcrumbs/breadcrumbs", () => ({
  Breadcrumb: (): null => null,
}));
vi.mock("./field-component", () => ({
  FieldComponent: ({
    definition,
    property,
  }: {
    definition: FormSettingNamespace;
    property: Property;
  }) => <p>{`${definition.handle}.${property.handle}`}</p>,
}));
vi.mock("./settings.embed", () => ({ FormEmbed: (): null => null }));
vi.mock("./settings", () => ({ TAB_EMBED: "embed", TAB_USAGE: "usage" }));
vi.mock("./settings.usage", () => {
  fixture.usageLoaded = true;
  return { FormUsage: () => <p>Usage tab mounted</p> };
});

it("shows the Save & Continue setting in Advanced Twig under its behavior namespace", async () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const container = document.createElement("div");
  const root = createRoot(container);
  try {
    fixture.section = "advanced-twig";
    await act(async () => root.render(<SettingsEditor />));
    expect(
      [...container.querySelectorAll("p")].map((node) => node.textContent),
    ).toEqual([
      "general.allowLegacyHtmlBlockTwig",
      "behavior.allowAdvancedSaveRedirectTwig",
    ]);
  } finally {
    fixture.section = "general";
    await act(() => root.unmount());
    vi.unstubAllGlobals();
  }
});

it("does not import or mount Usage & Stats until its tab opens", async () => {
  vi.stubGlobal("IS_REACT_ACT_ENVIRONMENT", true);
  const container = document.createElement("div");
  const root = createRoot(container);
  try {
    await act(async () => root.render(<SettingsEditor />));
    expect(container.textContent).toBe("General");
    expect(fixture.usageLoaded).toBe(false);
    expect(fixture.stats).not.toHaveBeenCalled();
    expect(fixture.usage).not.toHaveBeenCalled();
    fixture.section = "usage";
    await act(async () => root.render(<SettingsEditor />));
    expect(fixture.usageLoaded).toBe(true);
    expect(container.textContent).toBe("Usage tab mounted");
    fixture.section = "general";
    await act(async () => root.render(<SettingsEditor />));
    expect(container.textContent).toBe("General");
  } finally {
    act(() => root.unmount());
    vi.unstubAllGlobals();
  }
});
