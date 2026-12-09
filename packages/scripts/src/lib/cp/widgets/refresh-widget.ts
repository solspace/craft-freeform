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
  const craft = window.Craft;
  const body = new FormData();
  body.set("widgetId", String(widgetId));
  body.set(craft.csrfTokenName, craft.csrfTokenValue);
  if (options.formId !== undefined) {
    body.set("formId", options.formId);
  }
  const response = await fetch(craft.getCpUrl("freeform/widgets/refresh"), {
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
  await craft.appendHeadHtml(data.headHtml);
  await craft.appendBodyHtml(data.bodyHtml);
  return next;
}
