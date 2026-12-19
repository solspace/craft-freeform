import { getWidgetFrameHost } from "./frame-session";

type RenderedWidget = { html: string; headHtml: string; bodyHtml: string };
type CraftApi = {
  t(category: string, message: string): string;
  getCpUrl(path: string): string;
  csrfTokenName: string;
  csrfTokenValue: string;
  appendHeadHtml(html: string): Promise<void>;
  appendBodyHtml(html: string): Promise<void>;
};

declare global {
  interface Window {
    Craft: CraftApi;
  }
}

export async function refreshWidget(
  root: HTMLElement,
  initialize: (root: HTMLElement) => void,
  options: { formId?: string; isCurrent?: () => boolean } = {},
) {
  const widgetId = Number(root.dataset.widgetId);
  if (!widgetId) throw new Error("A saved widget is required.");
  const frame = root.closest<HTMLElement>("[data-widget-refresh-url]");
  const host = frame
    ? (getWidgetFrameHost() as (Window & typeof globalThis) | null)?.Craft
    : undefined;
  const craft = frame ? host : window.Craft;
  const endpoint =
    frame?.dataset.widgetRefreshUrl ??
    craft?.getCpUrl("freeform/widgets/refresh");
  const tokenName = craft?.csrfTokenName || frame?.dataset.widgetTokenName;
  const token = craft?.csrfTokenValue || frame?.dataset.widgetToken;
  if (!endpoint || !tokenName || !token)
    throw new Error("The widget could not be refreshed.");
  const body = new FormData();
  body.set("widgetId", String(widgetId));
  body.set(tokenName, token);
  if (options.formId !== undefined) {
    body.set("formId", options.formId);
  }
  const response = await fetch(endpoint, {
    method: "POST",
    body,
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
    },
  });
  if (!response.ok) {
    throw new Error("The widget could not be refreshed.");
  }
  const data = (await response.json()) as RenderedWidget;
  const template = document.createElement("template");
  template.innerHTML = data.html;
  const next = template.content.firstElementChild;
  if (
    !(next instanceof HTMLElement) ||
    next.dataset.widgetId !== String(widgetId) ||
    !root.isConnected ||
    (options.isCurrent && !options.isCurrent())
  ) {
    throw new Error("The widget could not be refreshed.");
  }
  // Bind widget handlers before Freeform's observer initializes the new form.
  initialize(next);
  root.replaceWith(next);
  if (frame) {
    await appendFrameAssets(document.head, data.headHtml);
    await appendFrameAssets(document.body, data.bodyHtml);
  } else {
    await craft!.appendHeadHtml(data.headHtml);
    await craft!.appendBodyHtml(data.bodyHtml);
  }
  return next;
}

// The authenticated refresh route supplies Craft's asset stack for this widget.
// Insert it in the frame's document so form scripts initialize there.
async function appendFrameAssets(target: HTMLElement, html: string) {
  const template = document.createElement("template");
  template.innerHTML = html;

  for (const node of Array.from(template.content.children)) {
    if (node instanceof HTMLLinkElement && node.rel === "stylesheet") {
      if (
        Array.from(
          document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]'),
        ).some(
          (link) =>
            link.href ===
            new URL(node.getAttribute("href")!, target.baseURI).href,
        )
      )
        continue;
      target.append(node);
    } else if (node instanceof HTMLScriptElement) {
      if (
        node.src &&
        Array.from(document.scripts).some(
          (script) =>
            script.src ===
            new URL(node.getAttribute("src")!, target.baseURI).href,
        )
      )
        continue;

      // Scripts parsed in an inert template do not execute when moved.
      const script = document.createElement("script");
      for (const attr of node.attributes)
        script.setAttribute(attr.name, attr.value);
      script.textContent = node.textContent;
      if (script.src || script.type === "module") {
        const loaded = new Promise<void>((resolve, reject) => {
          script.addEventListener("load", () => resolve(), { once: true });
          script.addEventListener("error", reject, { once: true });
        });
        target.append(script);
        await loaded;
      } else {
        target.append(script);
      }
    } else {
      target.append(node);
    }
  }
}
